<?php

namespace App\Services\Admin\Accounting;

use App\Enums\CollaboratorCommissionStatusEnum as CommissionStatus;
use App\Enums\OrderStatusEnum;
use App\Enums\ShipmentStatusEnum;
use App\Models\CollaboratorCommission;
use App\Models\CollaboratorPayout;
use App\Models\Order;
use App\Models\OrderRevenue;
use App\Models\Shipment;
use Carbon\CarbonImmutable;

/**
 * Posts what already happened in the shop (orders, courier fees, commissions, payouts) from a given day, and sets
 * that day as the start of automatic posting. Safe to run again: anything already in the books is skipped.
 */
class SalesBackfillService
{
    public function __construct(
        private readonly SalesPostingService $posting,
        private readonly OrderCostService $costs,
        private readonly AccountingSettings $settings,
    ) {
    }

    /**
     * @return array{from:string, dry_run:bool, orders:int, orders_costed:int, items_missing_cost:int, shipments:int, commissions:int, payouts:int}
     */
    public function run(string $from, bool $dryRun = false): array
    {
        $from = CarbonImmutable::parse($from)->startOfDay();
        $result = ['from' => $from->toDateString(), 'dry_run' => $dryRun, 'orders' => 0, 'orders_costed' => 0, 'items_missing_cost' => 0, 'shipments' => 0, 'commissions' => 0, 'payouts' => 0];

        $existing = $this->settings->salesPostingFrom();
        if (! $dryRun && (! $existing || $existing > $from->toDateString())) {
            $this->settings->set(AccountingSettings::SALES_POSTING_FROM, $from->toDateString());
        }
        // A dry run counts as if the start were already set.
        $enable = fn () => $dryRun ? true : $this->posting->enabledFor($from);

        // Oldest first, so stock bought earlier is consumed earlier.
        Order::query()
            ->where('status', OrderStatusEnum::COMPLETED->value)
            ->where('updated_at', '>=', $from)
            ->orderBy('updated_at')
            ->chunkById(200, function ($orders) use (&$result, $dryRun, $enable) {
                foreach ($orders as $order) {
                    if (OrderRevenue::query()->active()->where('order_id', $order->id)->exists()) {
                        continue;
                    }

                    $result['orders']++;

                    if ($dryRun || ! $enable()) {
                        continue;
                    }

                    $done = $this->posting->completeOrder($order, $order->updated_at);
                    $result['orders_costed'] += $done['costed'] > 0 && $done['missing'] === 0 ? 1 : 0;
                    $result['items_missing_cost'] += $done['missing'];
                }
            });

        Shipment::query()
            ->whereIn('status', [ShipmentStatusEnum::DELIVERED->value, ShipmentStatusEnum::RETURNED->value])
            ->where('cost', '>', 0)
            ->where('updated_at', '>=', $from)
            ->each(function (Shipment $shipment) use (&$result, $dryRun) {
                $already = \App\Models\JournalEntry::query()->where(['source_type' => 'shipment', 'source_id' => $shipment->id, 'event' => 'SHIPPING_COST'])->exists();

                if (! $already) {
                    $result['shipments']++;
                    $dryRun || $this->posting->postShippingCost($shipment, $shipment->updated_at);
                }
            });

        CollaboratorCommission::query()
            ->whereIn('status', [CommissionStatus::APPROVED->value, CommissionStatus::PAID->value])
            ->where('approved_at', '>=', $from)
            ->each(function (CollaboratorCommission $commission) use (&$result, $dryRun) {
                $already = \App\Models\JournalEntry::query()->where(['source_type' => 'collaborator_commission', 'source_id' => $commission->id])->where('event', 'like', 'EARNED%')->exists();

                if (! $already) {
                    $result['commissions']++;
                    $dryRun || $this->posting->postCommission($commission, $commission->approved_at);
                }
            });

        CollaboratorPayout::query()
            ->where('paid_at', '>=', $from)
            ->each(function (CollaboratorPayout $payout) use (&$result, $dryRun) {
                $already = \App\Models\JournalEntry::query()->where(['source_type' => 'collaborator_payout', 'source_id' => $payout->id, 'event' => 'PAYOUT'])->exists();

                if (! $already) {
                    $result['payouts']++;
                    $dryRun || $this->posting->postPayout($payout, $payout->paid_at);
                }
            });

        return $result;
    }

    /**
     * Costs every completed order that still has an item without one, oldest first. Used after buying the
     * missing goods.
     *
     * @return array{orders:int, costed:int, missing:int}
     */
    public function settlePending(): array
    {
        $result = ['orders' => 0, 'costed' => 0, 'missing' => 0];

        OrderRevenue::query()->active()->orderBy('entry_date')->orderBy('id')->each(function (OrderRevenue $revenue) use (&$result) {
            $order = Order::query()->find($revenue->order_id);

            if (! $order) {
                return;
            }

            $done = $this->costs->settle($order, $revenue->entry_date);
            $result['orders'] += $done['costed'] > 0 ? 1 : 0;
            $result['costed'] += $done['costed'];
            $result['missing'] += $done['missing'];
        });

        return $result;
    }
}
