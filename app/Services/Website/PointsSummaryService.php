<?php

namespace App\Services\Website;

use App\Models\User;
use App\Services\PointsService;
use App\Services\Website\Orders\OrderCalculationService;
use Throwable;

/**
 * The customer's points, as the website and the mobile app show them: balance, what it is
 * worth, how many could be used on the current cart, and the latest movements.
 */
class PointsSummaryService
{
    public function __construct(
        private PointsService $points,
        private CartService $carts,
        private OrderCalculationService $calculator,
    ) {
    }

    public function summary(User $user, int $historyLimit = 20): array
    {
        $user->refresh();

        $eligible = 0.0;
        $cart = $this->carts->getCart($user);
        if ($cart->items->isNotEmpty()) {
            try {
                $totals = $this->calculator->calculate($cart->items, $cart->promoCode);
                $eligible = max(0, $totals['subtotal'] - $totals['discount']);
            } catch (Throwable) {
                // A promo code that no longer applies fails checkout anyway; quote without it.
                $eligible = $this->calculator->calculateSubtotal($cart->items);
            }
        }

        $quote = $this->points->quote($user, $eligible);

        return [
            'balance'           => $quote['balance'],
            'balanceValue'      => round($quote['balance'] * $quote['pointValue'], 2),
            'pointValue'        => $quote['pointValue'],
            'pointsPerEgp'      => $this->points->purchaseRatio(),
            'minPointsToRedeem' => $quote['minPointsToRedeem'],
            'cart' => [
                'eligibleAmount'      => round($eligible, 2),
                'maxRedeemablePoints' => $quote['maxRedeemablePoints'],
                'maxDiscount'         => $quote['maxDiscount'],
                'canRedeem'           => $quote['canRedeem'],
            ],
            'transactions' => $user->pointsTransactions()
                ->orderByDesc('id')
                ->limit($historyLimit)
                ->get()
                ->map(fn ($t) => [
                    'id'          => $t->id,
                    'points'      => (int) $t->points,
                    'type'        => $t->transaction_type,
                    'orderId'     => $t->source === 'ORDER' ? $t->reference_id : null,
                    'description' => $t->description,
                    'createdAt'   => $t->created_at,
                ])
                ->values(),
        ];
    }
}
