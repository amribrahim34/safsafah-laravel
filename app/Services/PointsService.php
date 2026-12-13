<?php

namespace App\Services;

use App\Enums\OrderStatusEnum;
use App\Enums\PointsRuleNameEnum;
use App\Enums\PointsSourceEnum;
use App\Enums\PointsTransactionTypeEnum;
use App\Models\Order;
use App\Models\PointsConfig;
use App\Models\PointsTransaction;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loyalty points.
 *
 * Earning: a customer earns PURCHASE_RATIO points per EGP paid for products (shipping excluded)
 * once the order is COMPLETED. If the order is later canceled, refunded or failed, those points
 * are taken back.
 *
 * Spending: at checkout a signed-in customer can turn points into a discount worth
 * POINTS_TO_CURRENCY_RATIO EGP each, from MIN_POINTS_TO_REDEEM points upwards, up to the
 * products total. Points never combine with another discount: not with a promo / gift wheel
 * code, and not while any product in the cart is on sale (see blockedBy). The points leave the
 * balance when the order is placed and come back if the order is canceled, refunded or failed.
 *
 * Every change is written to points_transactions with the order as reference, and the order's
 * own log is what decides whether an award or a refund already happened, so each runs once.
 */
class PointsService
{
    /** Order statuses that undo the points of an order. */
    public const VOID_STATUSES = [
        OrderStatusEnum::CANCELED->value,
        OrderStatusEnum::REFUNDED->value,
        OrderStatusEnum::FAILED->value,
    ];

    // ---------------------------------------------------------------------------------------
    // Settings
    // ---------------------------------------------------------------------------------------

    public function purchaseRatio(): float
    {
        return (float) ($this->getActiveConfig(PointsRuleNameEnum::PURCHASE_RATIO)?->rule_value ?? 0);
    }

    /** EGP that one point is worth at checkout; 0 means redemption is switched off. */
    public function pointValue(): float
    {
        return (float) ($this->getActiveConfig(PointsRuleNameEnum::POINTS_TO_CURRENCY_RATIO)?->rule_value ?? 0);
    }

    public function minPointsToRedeem(): int
    {
        return (int) ($this->getActiveConfig(PointsRuleNameEnum::MIN_POINTS_TO_REDEEM)?->rule_value ?? 0);
    }

    // ---------------------------------------------------------------------------------------
    // Earning
    // ---------------------------------------------------------------------------------------

    /** Points an order earns once it is completed. */
    public function pointsEarnedFor(Order $order): int
    {
        $ratio = $this->purchaseRatio();
        if ($ratio <= 0) {
            return 0;
        }

        $paidForProducts = (float) $order->subtotal
            - (float) $order->discount
            - (float) $order->points_discount;

        // round() first so 99.99999 from float maths does not lose a point.
        return max(0, (int) floor(round($paidForProducts * $ratio, 6)));
    }

    /**
     * Brings the order's points in line with its status. Called whenever the status changes,
     * from any path (customer cancel, admin panel, payment callbacks). Safe to call again.
     */
    public function syncWithOrder(Order $order): void
    {
        if (! $order->user_id) {
            return;
        }

        DB::transaction(function () use ($order) {
            $user = User::whereKey($order->user_id)->lockForUpdate()->first();
            if (! $user) {
                return;
            }

            $isVoid = in_array($order->status, self::VOID_STATUSES, true);
            $earned = $this->netForOrder($order, [
                PointsTransactionTypeEnum::PURCHASE,
                PointsTransactionTypeEnum::PURCHASE_REVERSAL,
            ]);
            // Stored as negative numbers, so flip the sign.
            $spent = -$this->netForOrder($order, [
                PointsTransactionTypeEnum::REDEMPTION,
                PointsTransactionTypeEnum::REDEMPTION_REFUND,
            ]);

            // 1. Points earned from the order.
            if ($order->status === OrderStatusEnum::COMPLETED->value && $earned <= 0) {
                $points = $this->pointsEarnedFor($order);
                if ($points > 0) {
                    $this->record($user, $points, PointsTransactionTypeEnum::PURCHASE, $order->id,
                        "Points earned from order #{$order->id}");
                }
            } elseif ($isVoid && $earned > 0) {
                // Never below zero: if the customer already spent them, take what is left.
                $points = min($earned, max(0, (int) $user->points));
                if ($points > 0) {
                    $this->record($user, -$points, PointsTransactionTypeEnum::PURCHASE_REVERSAL, $order->id,
                        "Points taken back, order #{$order->id} {$order->status}");
                }
            }

            // 2. Points the customer spent on the order.
            if ($isVoid && $spent > 0) {
                $this->record($user, $spent, PointsTransactionTypeEnum::REDEMPTION_REFUND, $order->id,
                    "Points returned, order #{$order->id} {$order->status}");
            } elseif (! $isVoid && (int) $order->points_redeemed > 0 && $spent <= 0) {
                // The order came back to life after its points were returned.
                $points = min((int) $order->points_redeemed, max(0, (int) $user->points));
                if ($points > 0) {
                    $this->record($user, -$points, PointsTransactionTypeEnum::REDEMPTION, $order->id,
                        "Points spent again, order #{$order->id} reopened");
                }
            }
        });
    }

    // ---------------------------------------------------------------------------------------
    // Spending
    // ---------------------------------------------------------------------------------------

    /** Points cannot be spent because a promo or gift wheel code is applied. */
    public const BLOCKED_BY_PROMO = 'promo_code';

    /** Points cannot be spent because a product in the cart is on sale. */
    public const BLOCKED_BY_DISCOUNT = 'discounted_product';

    /**
     * Why points cannot be spent on this cart, or null when they can.
     *
     * @param  Collection<int, \App\Models\CartItem>  $items  with their product
     */
    public function blockedBy(Collection $items, ?PromoCode $promoCode): ?string
    {
        if ($promoCode) {
            return self::BLOCKED_BY_PROMO;
        }

        $onSale = $items->contains(
            fn ($item) => $item->product && $item->product->final_price < (float) $item->product->price
        );

        return $onSale ? self::BLOCKED_BY_DISCOUNT : null;
    }

    /**
     * What the customer could spend against an order worth $eligibleAmount EGP of products.
     *
     * @return array{balance:int, pointValue:float, minPointsToRedeem:int, maxRedeemablePoints:int, maxDiscount:float, canRedeem:bool}
     */
    public function quote(User $user, float $eligibleAmount): array
    {
        $balance = max(0, (int) $user->points);
        $value = $this->pointValue();
        $min = $this->minPointsToRedeem();

        $max = 0;
        if ($value > 0 && $eligibleAmount > 0) {
            $byAmount = (int) floor(round($eligibleAmount / $value, 6));
            $max = min($balance, $byAmount);
            if ($max < $min) {
                $max = 0;
            }
        }

        return [
            'balance'             => $balance,
            'pointValue'          => $value,
            'minPointsToRedeem'   => $min,
            'maxRedeemablePoints' => $max,
            'maxDiscount'         => round($max * $value, 2),
            'canRedeem'           => $max > 0,
        ];
    }

    /**
     * Takes points off the customer for a new order. Must run inside the order's DB transaction
     * so a failed order never keeps the deduction. Locks the user row so two checkouts at the
     * same time cannot spend the same points twice.
     *
     * @return array{points:int, discount:float}
     */
    public function redeemForOrder(User $user, Order $order, float $eligibleAmount, ?int $requested = null): array
    {
        $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        $quote = $this->quote($locked, $eligibleAmount);

        if ($quote['pointValue'] <= 0) {
            throw new RuntimeException(__('messages.points_redemption_disabled'));
        }
        if ($quote['balance'] < max(1, $quote['minPointsToRedeem'])) {
            throw new RuntimeException(__('messages.points_below_minimum', ['min' => $quote['minPointsToRedeem']]));
        }
        if ($requested !== null && $requested < $quote['minPointsToRedeem']) {
            throw new RuntimeException(__('messages.points_below_minimum', ['min' => $quote['minPointsToRedeem']]));
        }
        if ($requested !== null && $requested > $quote['balance']) {
            throw new RuntimeException(__('messages.points_not_enough'));
        }
        if (! $quote['canRedeem']) {
            throw new RuntimeException(__('messages.points_cannot_be_used'));
        }

        $points = $requested !== null ? min($requested, $quote['maxRedeemablePoints']) : $quote['maxRedeemablePoints'];
        $discount = round($points * $quote['pointValue'], 2);

        $this->record($locked, -$points, PointsTransactionTypeEnum::REDEMPTION, $order->id,
            "Points spent on order #{$order->id}");
        $user->points = $locked->points;

        return ['points' => $points, 'discount' => $discount];
    }

    // ---------------------------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------------------------

    /** Kept for other callers (reviews, sign-up bonus) that add points outside an order. */
    public function credit(
        User $user,
        int $points,
        PointsTransactionTypeEnum $transactionType,
        ?PointsSourceEnum $source = null,
        ?int $referenceId = null,
        ?string $description = null,
    ): void {
        $user->increment('points', $points);

        PointsTransaction::create([
            'user_id'          => $user->id,
            'points'           => $points,
            'transaction_type' => $transactionType,
            'source'           => $source,
            'reference_id'     => $referenceId,
            'description'      => $description,
        ]);
    }

    private function record(User $user, int $points, PointsTransactionTypeEnum $type, int $orderId, string $description): void
    {
        $user->points = (int) $user->points + $points;
        $user->save();

        PointsTransaction::create([
            'user_id'          => $user->id,
            'points'           => $points,
            'transaction_type' => $type,
            'source'           => PointsSourceEnum::ORDER,
            'reference_id'     => $orderId,
            'description'      => $description,
        ]);
    }

    /** @param array<int, PointsTransactionTypeEnum> $types */
    private function netForOrder(Order $order, array $types): int
    {
        return (int) PointsTransaction::where('source', PointsSourceEnum::ORDER->value)
            ->where('reference_id', $order->id)
            ->whereIn('transaction_type', array_map(fn ($t) => $t->value, $types))
            ->sum('points');
    }

    private function getActiveConfig(PointsRuleNameEnum $ruleName): ?PointsConfig
    {
        return PointsConfig::where('rule_name', $ruleName)
            ->where('is_active', true)
            ->first();
    }
}
