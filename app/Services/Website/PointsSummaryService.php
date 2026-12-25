<?php

namespace App\Services\Website;

use App\Models\User;
use App\Services\PointsService;
use App\Services\Website\Orders\OrderCalculationService;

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

    public function summary(User $user, int $historyLimit = 20, bool $withBoxes = false): array
    {
        $user->refresh();

        $cart = $this->carts->getCart($user);
        $lines = $this->carts->lines($cart, $withBoxes);
        $blockedBy = $this->points->blockedBy($lines, $cart->promoCode);
        // With another discount in the cart there is nothing points may be spent on.
        $eligible = $blockedBy ? 0.0 : $this->calculator->calculateSubtotal($lines);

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
                'blockedBy'           => $blockedBy,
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
