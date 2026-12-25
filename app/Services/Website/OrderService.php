<?php

namespace App\Services\Website;

use App\Enums\OrderStatusEnum;
use App\Events\OrderCreated;
use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\PointsService;
use App\Services\Website\Boxes\GiftOrder;
use App\Support\GiftBoxes;
use App\Services\Website\Orders\OrderCalculationService;
use Exception;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OrderService
{
    public function __construct(
        private OrderCalculationService $calculationService,
        private PointsService $pointsService,
    ) {
    }

    /**
     * @param  bool  $withCartBoxes  take the gift boxes waiting in the cart. Only the website asks: the published
     *                               mobile app cannot show them, so it must never charge for them.
     */
    public function createOrder($user, array $data, bool $withCartBoxes = false)
    {
        $order = null;
        DB::transaction(function () use ($user, $data, $withCartBoxes, &$order) {
            // 1. Get User's Cart
            $cart = $user->cart()->with('items.product', 'promoCode')->first();

            $cartBoxes = $cart && $withCartBoxes && GiftBoxes::ready() ? $cart->boxes()->get() : collect();
            $boxRows = $data['boxes'] ?? $cartBoxes->map->toOrderInput()->all();

            if (!$cart || ($cart->items->isEmpty() && $boxRows === [])) {
                throw new Exception(__('messages.cart_is_empty'));
            }

            $gift = GiftOrder::from($boxRows, lock: true);
            $gift->assertPaymentAllowed($data['paymentType']);
            $lines = $cart->items->toBase()->concat($gift->lines());

            // 2. Calculate totals (validates promo code if present). Packaging is added after, so it never
            //    counts toward free shipping or a discount.
            $totals = $this->calculationService->calculate($lines, $cart->promoCode);
            $totals['total'] += $gift->packagingTotal();

            // 3. Resolve saved address or create a new Address
            $address = $this->resolveOrderAddress($user, $data);

            // 4. Create Order
            $order = Order::create([
                'user_id' => $user->id,
                'subtotal' => $totals['subtotal'],
                'discount' => $totals['discount'],
                'tax' => $totals['tax'],
                'shipping' => $totals['shipping'],
                'total' => $totals['total'],
                'status' => OrderStatusEnum::PENDING->value,
                'address_id' => $address->id,
                'recipient_phone' => $data['customerMobile'],
                'promo_code_id' => $cart->promo_code_id,
            ]);

            // 4b. Spend loyalty points, if asked. Runs in this transaction, so a failed order
            //     never keeps the deduction, and once per order.
            if (!empty($data['usePoints']) || !empty($data['pointsToRedeem'])) {
                $blockedBy = $this->pointsService->blockedBy($lines, $cart->promoCode);
                if ($blockedBy) {
                    throw new RuntimeException(__($blockedBy === PointsService::BLOCKED_BY_PROMO
                        ? 'messages.points_not_with_promo'
                        : 'messages.points_not_with_discount'));
                }
                $redeemed = $this->pointsService->redeemForOrder(
                    $user,
                    $order,
                    $totals['subtotal'],
                    isset($data['pointsToRedeem']) ? (int) $data['pointsToRedeem'] : null,
                );
                $order->update([
                    'points_redeemed' => $redeemed['points'],
                    'points_discount' => $redeemed['discount'],
                    'total' => max(0, round($order->total - $redeemed['discount'], 2)),
                ]);
            }

            // 5. Create Order Items
            foreach ($cart->items as $cartItem) {
                $price = $cartItem->product->price;
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $cartItem->product_id,
                    'quantity' => $cartItem->quantity,
                    'unit_price' => $price,
                    'total' => $price * $cartItem->quantity,
                ]);
            }

            $gift->writeTo($order);

            // 6. Create Payment Record
            Payment::create([
                'order_id' => $order->id,
                'payment_method' => $data['paymentType'],
                'payment_status' => 'PENDING',
                'amount' => $order->total,
                'currency' => 'SAR',
            ]);

            // 7. Increment promo code usage
            if ($cart->promoCode) {
                $cart->promoCode->increment('times_used');
            }

            // 8. Clear Cart
            $cart->items()->delete();
            if ($cartBoxes->isNotEmpty() && ! isset($data['boxes'])) {
                $cart->boxes()->delete();
            }
            $cart->update(['promo_code_id' => null]);

            $order = $order->load(['items.product.media', 'address', 'payment', ...Order::boxRelations()]);
        });
        OrderCreated::dispatch($order);
        return $order;
    }

    /**
     * Resolve an existing saved address belonging to the user or create a new one.
     */
    private function resolveOrderAddress($user, array $data): Address
    {
        if (!empty($data['addressId'])) {
            $address = Address::where('id', $data['addressId'])
                ->where('user_id', $user->id)
                ->first();

            if (!$address) {
                throw new Exception(__('messages.address_not_found'));
            }

            return $address;
        }

        return Address::create([
            'user_id' => $user->id,
            'name' => $data['customerName'],
            'details' => $data['customerAddress'],
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'notes' => $data['deliveryNotes'] ?? null,
        ]);
    }

    public function getOrderById(int $id, int $userId): Order
    {
        $order = Order::where('id', $id)
            ->where('user_id', $userId)
            ->with(['items.product.media', 'payment', 'address', 'shipment', ...Order::boxRelations()])
            ->first();

        if (!$order) {
            throw new Exception(__('messages.order_not_found'));
        }

        return $order;
    }

    public function cancelOrder(int $id, int $userId): void
    {
        $order = $this->getOrderById($id, $userId);

        // A booked parcel is already with a courier, whatever the order status still says.
        if ($order->status !== OrderStatusEnum::PENDING->value || $order->shipment) {
            throw new RuntimeException(__('messages.order_cannot_be_canceled'));
        }

        $order->update(['status' => OrderStatusEnum::CANCELED->value]);
    }

    /**
     * @param  array<int, string>  $statuses  Only orders in one of these statuses; empty means all.
     */
    public function getOrders($user, $perPage = 10, array $statuses = [])
    {
        return Order::where('user_id', $user->id)
            ->when($statuses !== [], fn ($q) => $q->whereIn('status', $statuses))
            ->with(['items.product.media', 'payment', 'address', 'shipment', ...Order::boxRelations()])
            ->latest()
            ->paginate($perPage);
    }

    /**
     * How many of the user's orders are in each status, for the status tabs.
     *
     * @return array<string, int>
     */
    public function getStatusCounts($user): array
    {
        $rows = Order::where('user_id', $user->id)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return collect(OrderStatusEnum::values())
            ->mapWithKeys(fn (string $status) => [$status => (int) ($rows[$status] ?? 0)])
            ->all();
    }

    /**
     * Reads the `status` query value: one status or a comma-separated list.
     * Unknown values are dropped, and the old CANCELLED spelling is read as CANCELED.
     *
     * @return array<int, string>
     */
    public static function parseStatusFilter(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $aliases = ['CANCELLED' => OrderStatusEnum::CANCELED->value];

        return collect(explode(',', $raw))
            ->map(fn (string $value) => strtoupper(trim($value)))
            ->map(fn (string $value) => $aliases[$value] ?? $value)
            ->filter(fn (string $value) => OrderStatusEnum::tryFrom($value) !== null)
            ->unique()
            ->values()
            ->all();
    }
}
