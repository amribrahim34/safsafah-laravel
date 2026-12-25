<?php

namespace App\Http\Resources\Website;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $items = CartItemResource::collection($this->items);
        $boxes = \App\Support\GiftBoxes::ready()
            ? $this->resource->loadMissing('boxes.box.items.product.media')->boxes->filter(fn ($b) => $b->box !== null)->values()
            : collect();
        $sellable = $boxes->filter(fn ($b) => $b->box->is_active && $b->box->isAvailable());
        $defaultPackaging = $boxes->isEmpty() ? 0.0 : \App\Support\GiftBoxes::settings()['packaging_price'];
        $packaging = (float) $sellable->sum(fn ($b) => $b->box->packagingPrice($defaultPackaging));

        $subtotal = $this->calculateSubtotal() + (float) $sellable->sum(
            fn ($b) => $b->box->items->sum(fn ($i) => $i->product->price * $i->quantity)
        );
        $discount = $this->calculateDiscount($subtotal);
        $totalPrice = $subtotal - $discount;

        return [
            'cartId' => $this->id,
            'items' => $items,
            'totalPrice' => $totalPrice + $packaging,
            'totalItems' => $items->sum('quantity') + $boxes->count(),
            'subtotal' => $subtotal,
            'promoCode' => $this->promoCode?->code,
            'discountAmount' => $discount,
            'finalPrice' => max(0, $subtotal - $discount) + $packaging,
            'packaging' => $packaging,
            'boxes' => $boxes->map(fn ($b) => CartBoxPresenter::present($b, $defaultPackaging))->all(),
        ];
    }

    private function calculateSubtotal(): float
    {
        return $this->items->sum(fn($item) => $item->product->price * $item->quantity);
    }

    private function calculateDiscount(float $subtotal): float
    {
        $promoCode = $this->promoCode;

        if (!$promoCode) {
            return 0;
        }

        if ($promoCode->is_percent) {
            $discount = $subtotal * ($promoCode->discount / 100);

            if ($promoCode->max_discount_amount) {
                $discount = min($discount, (float) $promoCode->max_discount_amount);
            }
        } else {
            $discount = (float) $promoCode->discount;
        }

        return $discount ?? 0;
    }
}
