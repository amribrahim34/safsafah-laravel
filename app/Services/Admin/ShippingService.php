<?php

namespace App\Services\Admin;

use App\Enums\OrderStatusEnum;
use App\Enums\ShipmentStatusEnum;
use App\Exceptions\ShippingException;
use App\Exceptions\ShippingOutcomeUnknownException;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Shipping\Contracts\ShippingProvider;
use App\Services\Shipping\Data\ShipmentData;
use App\Services\Shipping\ShippingManager;
use App\Support\EmailAddress;
use App\Support\GiftBoxes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Pricing, booking and discarding an order's shipment, with whichever carrier the admin picks. */
class ShippingService
{
    /** A booking younger than this may still be waiting for the carrier's answer. */
    private const BOOKING_GRACE_MINUTES = 2;

    public function __construct(private readonly ShippingManager $shipping) {}

    /** The values the shipping form starts with. */
    public function defaults(Order $order): array
    {
        $order->loadMissing(['user', 'address', 'items', 'payment']);
        $defaults = config('shipping.defaults');
        $isCashOnDelivery = $order->payment?->payment_method === 'CASH_ON_DELIVERY'
            && $order->payment?->payment_status !== 'PAID';

        // A gift sent to her address: the courier deals with her, everything else stays with the buyer.
        $gift = GiftBoxes::ready() ? $order->boxes()->where('ships_to_recipient', true)->first() : null;

        return [
            'recipient_name' => $gift?->card_to ?: ($order->address?->name ?: $order->user?->name),
            'phone' => $gift?->recipient_phone ?: ($order->recipient_phone ?: $order->user?->mobile),
            'address' => $order->address?->details,
            'weight' => round(max($defaults['min_weight_kg'], $order->items->sum('quantity') * $defaults['weight_per_item_kg']), 2),
            'pieces' => 1,
            'cod_amount' => $isCashOnDelivery ? round((float) $order->total, 2) : 0,
        ];
    }

    /**
     * Asks every carrier for a price. One that fails still gets a row, with the reason.
     *
     * @return array<int, array<string, mixed>>
     */
    public function quotes(Order $order, array $input): array
    {
        $data = $this->shipmentData($order, $input);

        $quotes = collect($this->shipping->all())->map(function (ShippingProvider $provider) use ($data, $order) {
            $row = [
                'provider' => $provider->key(),
                'name' => $provider->name(),
                'configured' => $provider->isConfigured(),
                'amount' => null,
                'currency' => null,
                'error' => null,
                'cheapest' => false,
            ];

            try {
                $quote = $provider->rate($data);
                $row['amount'] = $quote->amount;
                $row['currency'] = $quote->currency;
            } catch (ShippingException $e) {
                $row['error'] = $e->getMessage();
            } catch (Throwable $e) {
                Log::error(__METHOD__.' | rate failed', ['order_id' => $order->id, 'provider' => $provider->key(), 'error' => $e->getMessage()]);
                $row['error'] = __('shipping.unreadable', ['provider' => $provider->name()]);
            }

            return $row;
        });

        // "Cheapest" only means something when there is more than one price to compare.
        $priced = $quotes->whereNotNull('amount');
        $cheapest = $priced->count() > 1 ? $priced->min('amount') : null;

        return $quotes
            ->map(fn (array $row) => ['cheapest' => $cheapest !== null && $row['amount'] === $cheapest] + $row)
            ->values()
            ->all();
    }

    public function book(Order $order, string $providerKey, array $input): Shipment
    {
        $provider = $this->shipping->provider($providerKey);

        if (! $provider->isConfigured()) {
            throw new ShippingException(__('shipping.not_configured', ['provider' => $provider->name()]));
        }

        $data = $this->shipmentData($order, $input);
        $shipment = $this->reserve($order, $provider, $data);

        // Stored for the shop's own records; a carrier that cannot price can still book.
        try {
            $quote = $provider->rate($data);
            $shipment->update(['cost' => $quote->amount, 'cost_currency' => $quote->currency]);
        } catch (Throwable $e) {
            Log::warning(__METHOD__.' | no price before booking', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }

        Log::info(__METHOD__.' | booking shipment', ['order_id' => $order->id, 'provider' => $provider->key()]);

        try {
            $booked = $provider->createShipment($data);
        } catch (ShippingException $e) {
            if ($e instanceof ShippingOutcomeUnknownException) {
                $shipment->update(['status' => ShipmentStatusEnum::UNKNOWN]);
            } else {
                // Refused outright, so free the order for another try.
                $shipment->delete();
            }

            throw $e;
        } catch (Throwable $e) {
            $shipment->update(['status' => ShipmentStatusEnum::UNKNOWN]);
            Log::error(__METHOD__.' | booking outcome unknown', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            throw $e;
        }

        $shipment->update([
            'status' => ShipmentStatusEnum::CREATED,
            'tracking_number' => $booked->trackingNumber,
            'label_url' => $booked->labelUrl,
        ]);

        Log::info(__METHOD__.' | shipment booked', ['order_id' => $order->id, 'tracking_number' => $booked->trackingNumber]);

        return $shipment;
    }

    /** Removes the shop's record only; no carrier call is made. */
    public function discard(Order $order): void
    {
        $shipment = $order->shipment;

        if (! $shipment) {
            throw new ShippingException(__('shipping.no_shipment'));
        }

        if ($shipment->status === ShipmentStatusEnum::BOOKING
            && $shipment->created_at->gt(now()->subMinutes(self::BOOKING_GRACE_MINUTES))) {
            throw new ShippingException(__('shipping.booking_in_progress'));
        }

        Log::info(__METHOD__.' | shipment record discarded', [
            'order_id' => $order->id,
            'provider' => $shipment->provider,
            'tracking_number' => $shipment->tracking_number,
        ]);

        $shipment->delete();
    }

    /** Claims the order's one shipment slot before the carrier is called. */
    private function reserve(Order $order, ShippingProvider $provider, ShipmentData $data): Shipment
    {
        try {
            return DB::transaction(function () use ($order, $provider, $data) {
                $locked = Order::lockForUpdate()->findOrFail($order->id);

                if (in_array($locked->status, $this->unshippableStatuses(), true)) {
                    throw new ShippingException(__('shipping.order_not_shippable'));
                }

                if (Shipment::where('order_id', $locked->id)->exists()) {
                    throw new ShippingException(__('shipping.already_booked'));
                }

                return Shipment::create([
                    'order_id' => $locked->id,
                    'provider' => $provider->key(),
                    'status' => ShipmentStatusEnum::BOOKING,
                    'cod_amount' => $data->codAmount,
                    'weight' => $data->weight,
                    'pieces' => $data->pieces,
                    'city' => $data->city,
                    'address' => $data->address,
                    'phone' => $data->recipientPhone,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ShippingException(__('shipping.already_booked'));
        }
    }

    /** @return array<int, string> */
    private function unshippableStatuses(): array
    {
        return array_map(fn (OrderStatusEnum $status) => $status->value, [
            OrderStatusEnum::COMPLETED,
            OrderStatusEnum::CANCELED,
            OrderStatusEnum::REFUNDED,
            OrderStatusEnum::FAILED,
            OrderStatusEnum::ON_HOLD,
        ]);
    }

    private function shipmentData(Order $order, array $input): ShipmentData
    {
        $order->loadMissing(['user', 'address']);
        $email = $order->user?->email;

        return new ShipmentData(
            reference: (string) $order->id,
            recipientName: $input['recipient_name'],
            recipientPhone: $input['phone'],
            recipientEmail: $email && EmailAddress::isDeliverable($email) ? $email : null,
            address: $input['address'],
            city: $input['city'],
            weight: (float) $input['weight'],
            pieces: (int) $input['pieces'],
            codAmount: round((float) $input['cod_amount'], 2),
            notes: $order->address?->notes,
        );
    }
}
