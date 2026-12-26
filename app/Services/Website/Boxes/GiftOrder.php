<?php

namespace App\Services\Website\Boxes;

use App\Models\Box;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\EgyptianMobile;
use App\Support\GiftBoxes;
use App\Support\GiftPages;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The gift boxes of one order: checked and priced from the database (nothing the client says about money is read),
 * then written as ordinary order items plus one gift slip per box.
 */
class GiftOrder
{
    /**
     * @param  array<int, array{box: Box, input: array, items: Collection, packaging_price: float}>  $boxes
     */
    private function __construct(private readonly array $boxes, private readonly float $packagingCost) {}

    /**
     * @param  array<int, array<string, mixed>>  $rows  as sent to the order endpoints, see CartBox::toOrderInput()
     * @param  bool  $lock  lock the products until the surrounding transaction ends
     *
     * @throws ValidationException keyed boxes.{index}.{field}
     */
    public static function from(array $rows, bool $lock = false): self
    {
        $rows = array_values($rows);

        if ($rows === []) {
            return new self([], 0);
        }

        if (! GiftBoxes::ready()) {
            throw ValidationException::withMessages(['boxes' => __('messages.gift_unavailable')]);
        }

        $settings = GiftBoxes::settings();
        $today = GiftBoxes::today();
        $boxes = Box::query()->active()->with('items')->findMany(array_column($rows, 'boxId'))->keyBy('id');
        $products = Product::query()
            ->whereIn('id', $boxes->flatMap->items->pluck('product_id')->filter()->unique())
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get()
            ->keyBy('id');

        $resolved = [];

        foreach ($rows as $i => $row) {
            $box = $boxes->get($row['boxId']);
            $box?->items->each(fn ($item) => $item->setRelation('product', $products->get($item->product_id)));

            if (! $box || ! $box->isAvailable()) {
                throw ValidationException::withMessages(["boxes.$i.boxId" => __('messages.gift_box_unavailable')]);
            }

            if ($row['neededBy'] < $today) {
                throw ValidationException::withMessages(["boxes.$i.neededBy" => __('messages.gift_date_passed')]);
            }

            $resolved[] = [
                'box' => $box,
                'input' => self::clean($row, $i),
                'items' => $box->items->map(fn ($item) => (object) [
                    'product' => $item->product,
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                ]),
                'packaging_price' => $box->packagingPrice($settings['packaging_price']),
            ];
        }

        // Every box of an order goes to one address.
        $destinations = collect($resolved)->map(fn ($b) => $b['input']['ships_to_recipient'] ? $b['input']['recipient_phone'] : '')->unique();
        if ($destinations->count() > 1) {
            throw ValidationException::withMessages(['boxes' => __('messages.gift_one_address')]);
        }

        if ($resolved[0]['input']['ships_to_recipient'] && $settings['prepay_details'] === null) {
            throw ValidationException::withMessages(['boxes.0.shipsToRecipient' => __('messages.gift_ship_to_recipient_off')]);
        }

        return new self($resolved, $settings['packaging_cost']);
    }

    private static function clean(array $row, int $i): array
    {
        $toRecipient = filter_var($row['shipsToRecipient'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $phone = null;

        if ($toRecipient) {
            $phone = EgyptianMobile::normalize($row['recipientPhone'] ?? null);
            if (! $phone) {
                throw ValidationException::withMessages(["boxes.$i.recipientPhone" => __('messages.gift_recipient_phone')]);
            }
        }

        return [
            'card_from' => trim($row['cardFrom']),
            'card_to' => trim($row['cardTo']),
            'card_message' => trim($row['cardMessage']),
            'needed_by' => $row['neededBy'],
            'ships_to_recipient' => $toRecipient,
            'recipient_phone' => $phone,
            ...GiftPages::ready() ? ['gift_page_slug' => GiftPages::knownSlug($row['giftPageSlug'] ?? null)] : [],
        ];
    }

    /** The boxes' products, in the shape the order calculation reads. */
    public function lines(): Collection
    {
        return collect($this->boxes)->flatMap(fn ($b) => $b['items'])->values();
    }

    public function packagingTotal(): float
    {
        return round((float) collect($this->boxes)->sum('packaging_price'), 2);
    }

    public function isEmpty(): bool
    {
        return $this->boxes === [];
    }

    public function shipsToRecipient(): bool
    {
        return (bool) ($this->boxes[0]['input']['ships_to_recipient'] ?? false);
    }

    /** The name on the parcel when it goes to the person being given the gift. */
    public function recipientName(): ?string
    {
        return $this->shipsToRecipient() ? $this->boxes[0]['input']['card_to'] : null;
    }

    /** A courier collecting cash would ask the person being surprised to pay for her own present. */
    public function assertPaymentAllowed(string $paymentType): void
    {
        if ($this->shipsToRecipient() && $paymentType === 'CASH_ON_DELIVERY') {
            throw ValidationException::withMessages(['paymentType' => __('messages.gift_no_cod')]);
        }
    }

    /** Writes the gift slips and their order items. Call inside the order's transaction. */
    public function writeTo(Order $order): void
    {
        foreach ($this->boxes as $entry) {
            $slip = $order->boxes()->create([
                'box_id' => $entry['box']->id,
                'box_name' => $entry['box']->name_ar,
                'packaging_price' => $entry['packaging_price'],
                'packaging_cost' => $this->packagingCost,
                ...$entry['input'],
            ]);

            foreach ($entry['items'] as $line) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'order_box_id' => $slip->id,
                    'product_id' => $line->product_id,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->product->price,
                    'total' => $line->product->price * $line->quantity,
                ]);
            }
        }
    }
}
