<?php

namespace App\Services\Website;

use App\Models\Box;
use App\Models\Cart;
use App\Models\CartBox;
use App\Models\PromoCode;
use App\Services\Website\Boxes\GiftOrder;
use App\Services\Website\Orders\OrderCalculationService;
use App\Support\GiftBoxes;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function __construct(private OrderCalculationService $calculationService)
    {
    }

    public function getCart($user): Cart
    {
        return Cart::firstOrCreate(
            ['user_id' => $user->id],
            ['promo_code_id' => null]
        )->load(['items.product', 'promoCode']);
    }

    /**
     * Everything that counts as products: the loose items, plus what is inside the boxes that can still be bought.
     * The mobile app does not show boxes, so it leaves them out.
     */
    public function lines(Cart $cart, bool $withBoxes): Collection
    {
        $lines = $cart->items->toBase();

        if (! $withBoxes || ! GiftBoxes::ready()) {
            return $lines;
        }

        $cart->loadMissing('boxes.box.items.product');

        return $lines->concat(
            $cart->boxes
                ->filter(fn (CartBox $b) => $b->box?->is_active && $b->box->isAvailable())
                ->flatMap(fn (CartBox $b) => $b->box->items->map(fn ($item) => (object) [
                    'product'    => $item->product,
                    'product_id' => $item->product_id,
                    'quantity'   => $item->quantity,
                ]))
        );
    }

    public function addItem($user, array $data): Cart
    {
        $cart = $this->getCart($user);
        $productId = $data['productId'];
        $quantity = $data['quantity'] ?? 1;

        $cartItem = $cart->items()->where('product_id', $productId)->first();

        if ($cartItem) {
            $cartItem->quantity += $quantity;
            $cartItem->save();
        } else {
            $cart->items()->create([
                'product_id' => $productId,
                'quantity' => $quantity,
            ]);
        }

        return $cart->load(['items.product', 'promoCode']);
    }

    public function updateItem($user, $cartItemId, array $data): Cart
    {
        $cart = $this->getCart($user);
        $cartItem = $cart->items()->where('id', $cartItemId)->firstOrFail();

        $cartItem->quantity = $data['quantity'];
        $cartItem->save();

        return $cart->load(['items.product', 'promoCode']);
    }

    public function removeItem($user, $cartItemId): Cart
    {
        $cart = $this->getCart($user);
        $cart->items()->where('id', $cartItemId)->delete();

        return $cart->load(['items.product', 'promoCode']);
    }

    /** @param  array<string, mixed>  $data  the box, its card and delivery choice */
    public function addBox($user, array $data): Cart
    {
        $attributes = $this->checkedBox($data);
        $cart = $this->getCart($user);

        if ($cart->boxes()->count() >= 20) {
            throw ValidationException::withMessages(['boxId' => __('messages.gift_box_unavailable')]);
        }

        $cart->boxes()->create($attributes);
        $this->sendAllTo($cart, $attributes);

        return $cart->load(['items.product', 'promoCode']);
    }

    public function updateBox($user, int $cartBoxId, array $data): Cart
    {
        $cart = $this->getCart($user);
        $cartBox = $cart->boxes()->findOrFail($cartBoxId);
        $attributes = $this->checkedBox([...$cartBox->toOrderInput(), ...$data]);

        $cartBox->update($attributes);
        $this->sendAllTo($cart, $attributes);

        return $cart->load(['items.product', 'promoCode']);
    }

    public function removeBox($user, int $cartBoxId): Cart
    {
        $cart = $this->getCart($user);
        $cart->boxes()->whereKey($cartBoxId)->delete();

        return $cart->load(['items.product', 'promoCode']);
    }

    /** The products inside these boxes, once per box asked for. Boxes that cannot be bought count for nothing. */
    public function boxLines(array $boxIds): Collection
    {
        if ($boxIds === [] || ! GiftBoxes::ready()) {
            return collect();
        }

        $boxes = Box::query()->active()->with('items.product')->findMany($boxIds)->keyBy('id');

        return collect($boxIds)
            ->map(fn ($id) => $boxes->get($id))
            ->filter(fn (?Box $box) => $box !== null && $box->isAvailable())
            ->flatMap(fn (Box $box) => $box->items->map(fn ($item) => (object) [
                'product'    => $item->product,
                'product_id' => $item->product_id,
                'quantity'   => $item->quantity,
            ]))
            ->values();
    }

    /** @param  Collection|null  $extra  lines that are bought with the order but are not in the server cart */
    public function applyPromo($user, string $code, bool $withBoxes = false, ?Collection $extra = null): Cart
    {
        $cart = $this->getCart($user);
        $promoCode = PromoCode::where('code', $code)->firstOrFail();

        $subtotal = $this->calculationService->calculateSubtotal($this->lines($cart, $withBoxes)->concat($extra ?? []));
        $this->calculationService->validatePromoCode($promoCode, $subtotal);

        $cart->promo_code_id = $promoCode->id;
        $cart->save();

        return $cart->load(['items.product', 'promoCode']);
    }

    public function removePromo($user): Cart
    {
        $cart = $this->getCart($user);
        $cart->promo_code_id = null;
        $cart->save();

        return $cart->load(['items.product', 'promoCode']);
    }

    /** The same checks an order makes, reported on the field of the box form. */
    private function checkedBox(array $data): array
    {
        try {
            GiftOrder::from([$data]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($messages, $key) => [preg_replace('/^boxes\.0\./', '', $key) => $messages])->all()
            );
        }

        $toRecipient = (bool) ($data['shipsToRecipient'] ?? false);

        return [
            'box_id'             => $data['boxId'],
            'card_from'          => trim($data['cardFrom']),
            'card_to'            => trim($data['cardTo']),
            'card_message'       => trim($data['cardMessage']),
            'needed_by'          => $data['neededBy'],
            'ships_to_recipient' => $toRecipient,
            'recipient_phone'    => $toRecipient ? \App\Support\EgyptianMobile::normalize($data['recipientPhone'] ?? null) : null,
            ...\App\Support\GiftPages::ready() ? ['gift_page_slug' => \App\Support\GiftPages::knownSlug($data['giftPageSlug'] ?? null)] : [],
        ];
    }

    /** One order ships to one address, so the latest choice applies to every box in the cart. */
    private function sendAllTo(Cart $cart, array $attributes): void
    {
        $cart->boxes()->update([
            'ships_to_recipient' => $attributes['ships_to_recipient'],
            'recipient_phone'    => $attributes['recipient_phone'],
        ]);
    }
}
