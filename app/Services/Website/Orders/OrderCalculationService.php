<?php

namespace App\Services\Website\Orders;

use App\Exceptions\PromoCodeException;
use App\Models\PromoCode;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Collection;

class OrderCalculationService
{
    private const SHIPPING_COST = 50;
    private const FREE_SHIPPING_THRESHOLD = 2000;
    
    public function calculateSubtotal(Collection $items): float
    {
        return $items->sum(fn($item) => $item->product->price * $item->quantity);
    }

    /** @throws PromoCodeException with the reason, in the shopper's language. */
    public function validatePromoCode(PromoCode $promoCode, float $subtotal): void
    {
        if (!$promoCode->active) {
            throw new PromoCodeException(__('website/promo.inactive'));
        }

        if ($promoCode->expiry_date && $promoCode->expiry_date->isPast()) {
            throw new PromoCodeException(__('website/promo.expired'));
        }

        if ($promoCode->usage_limit && $promoCode->times_used >= $promoCode->usage_limit) {
            throw new PromoCodeException(__('website/promo.used'));
        }

        if ($promoCode->min_order_value && $subtotal < $promoCode->min_order_value) {
            throw new PromoCodeException(__('website/promo.min_order', ['amount' => (float) $promoCode->min_order_value]));
        }
    }

    public function calculateDiscount(PromoCode $promoCode, float $subtotal): float
    {
        if ($promoCode->is_percent) {
            $discount = $subtotal * ($promoCode->discount / 100);

            if ($promoCode->max_discount_amount) {
                $discount = min($discount, (float) $promoCode->max_discount_amount);
            }
        } else {
            $discount = (float) $promoCode->discount;
        }

        return min($discount, $subtotal);
    }

    public function calculateProductDiscount(Collection $items): float
    {
        $productDiscount = 0;
        foreach ($items as $item) {
            if (!$item->product) {
                throw new Exception('Product not found for cart item.');
            }
            if (!$item->product->discount) {
                continue;
            }
            if ($item->product->discount < 0) {
                throw new Exception('Product discount cannot be negative.');
            }
            if ($item->product->discount > $item->product->price) {
                throw new Exception('Product discount cannot exceed product price.');
            }
            if ($item->quantity <= 0) {
                throw new Exception('Product quantity must be greater than zero.');
            }
            if (Carbon::now()->lt($item->product->discount_starts_at) || Carbon::now()->gt($item->product->discount_ends_at)) {
                continue;
                
            }
            $productDiscount += $item->product->discount * $item->quantity;
        }

        return $productDiscount;
    }

    public function calculate(Collection $items, ?PromoCode $promoCode = null): array
    {
        $subtotal = $this->calculateSubtotal($items);
        $discount = 0;

        if ($promoCode) {
            $this->validatePromoCode($promoCode, $subtotal);
            $discount = $this->calculateDiscount($promoCode, $subtotal);
        } else{
             $discount = $this->calculateProductDiscount($items);
        }

        $tax = 0;
        $shipping = $subtotal >= self::FREE_SHIPPING_THRESHOLD ? 0 : self::SHIPPING_COST;
        $total = max(0, $subtotal - $discount + $tax + $shipping);

        return compact('subtotal', 'discount', 'tax', 'shipping', 'total');
    }
}
