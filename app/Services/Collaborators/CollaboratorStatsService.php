<?php

namespace App\Services\Collaborators;

use App\Enums\CollaboratorCommissionStatusEnum as CommissionStatus;
use App\Models\Collaborator;
use Carbon\CarbonImmutable;

class CollaboratorStatsService
{
    /**
     * Money figures for one collaborator. Only delivered orders are counted as earned;
     * orders still on their way are only counted, never added to a balance.
     *
     * @param  string|null  $month  "YYYY-MM"; defaults to the current month
     * @return array<string, mixed>
     */
    public function summary(Collaborator $collaborator, ?string $month = null): array
    {
        $start = $month
            ? CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth()
            : CarbonImmutable::now()->startOfMonth();
        $end = $start->endOfMonth();

        $earnedStatuses = [CommissionStatus::APPROVED->value, CommissionStatus::PAID->value];
        $commissions = $collaborator->commissions();

        $monthQuery = (clone $commissions)
            ->whereIn('status', $earnedStatuses)
            ->whereBetween('approved_at', [$start, $end]);

        $balanceOwed = (float) (clone $commissions)->where('status', CommissionStatus::APPROVED->value)->sum('amount');
        $totalPaid = (float) (clone $commissions)->where('status', CommissionStatus::PAID->value)->sum('amount');

        return [
            'month'                  => $start->format('Y-m'),
            'monthDeliveredOrders'   => (clone $monthQuery)->count(),
            'monthEarned'            => round((float) (clone $monthQuery)->sum('amount'), 2),
            'balanceOwed'            => round($balanceOwed, 2),
            'totalPaid'              => round($totalPaid, 2),
            'totalEarned'            => round($balanceOwed + $totalPaid, 2),
            'pendingOrders'          => (clone $commissions)->where('status', CommissionStatus::PENDING->value)->count(),
        ];
    }
}
