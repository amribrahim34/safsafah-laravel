<?php

namespace App\Services\Collaborators;

use App\Enums\CollaboratorCommissionStatusEnum as CommissionStatus;
use App\Enums\CollaboratorStatusEnum;
use App\Enums\OrderStatusEnum;
use App\Models\CollaboratorCommission;
use App\Models\Order;
use App\Models\PromoCode;

/**
 * Keeps one commission per order in step with the order.
 *
 * The commission is recorded when an order is placed with a collaborator's promo code, but it
 * only counts as earned once the order is delivered (COMPLETED). Until then it stays PENDING
 * and is not part of any balance. Once a payout has settled it (PAID) nothing changes it.
 */
class CollaboratorCommissionService
{
    /**
     * Called when an order is created. Does nothing unless the order used the promo code of an
     * active collaborator.
     */
    public function recordForOrder(Order $order): ?CollaboratorCommission
    {
        if (! $order->promo_code_id) {
            return null;
        }

        $promoCode = PromoCode::with('collaborator')->find($order->promo_code_id);
        $collaborator = $promoCode?->collaborator;

        if (! $collaborator || $collaborator->status !== CollaboratorStatusEnum::ACTIVE->value) {
            return null;
        }

        if ($order->collaboratorCommission()->exists()) {
            return $order->collaboratorCommission;
        }

        // What the percentage applies to: the order after discounts, shipping excluded.
        $base = max(0, round((float) $order->subtotal - (float) $order->discount, 2));
        $rate = (float) $collaborator->commission_rate;

        $commission = CollaboratorCommission::create([
            'collaborator_id' => $collaborator->id,
            'order_id'        => $order->id,
            'promo_code_id'   => $promoCode->id,
            'commission_base' => $base,
            'commission_rate' => $rate,
            'amount'          => round($base * $rate / 100, 2),
        ]);

        $this->syncWithOrder($order);

        return $commission->refresh();
    }

    /**
     * Moves the commission to the state the order's status calls for. Safe to call any time.
     */
    public function syncWithOrder(Order $order): void
    {
        $commission = $order->collaboratorCommission()->first();

        if (! $commission || $commission->status === CommissionStatus::PAID->value) {
            return;
        }

        $status = $this->statusFor($order->status);

        $commission->update([
            'status'      => $status->value,
            // Stamped once, when the order is first delivered; cleared if it stops being delivered.
            'approved_at' => $status === CommissionStatus::APPROVED
                ? ($commission->approved_at ?? now())
                : null,
        ]);
    }

    public function statusFor(?string $orderStatus): CommissionStatus
    {
        return match ($orderStatus) {
            OrderStatusEnum::COMPLETED->value => CommissionStatus::APPROVED,
            OrderStatusEnum::CANCELED->value,
            OrderStatusEnum::REFUNDED->value,
            OrderStatusEnum::FAILED->value    => CommissionStatus::CANCELLED,
            default                           => CommissionStatus::PENDING,
        };
    }
}
