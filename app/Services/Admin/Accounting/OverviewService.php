<?php

namespace App\Services\Admin\Accounting;

use App\Enums\PeriodStatusEnum;
use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * The one-screen picture: where the money is, how the month is going, what is owed to us and by us, and what needs
 * the owner's attention. Amounts are returned in pounds.
 */
class OverviewService
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly CodService $cod,
        private readonly PurchaseService $purchases,
        private readonly InventoryService $inventory,
        private readonly ReconciliationService $reconciliation,
        private readonly AccountingSettings $settings,
        private readonly ClosingChecks $checks,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(): array
    {
        $today = CarbonImmutable::today();
        $monthStart = $today->startOfMonth()->toDateString();
        $prev = $today->subMonthNoOverflow();

        $cash = Account::query()->where('is_cash', true)->where('is_active', true)->orderBy('code')->get()->map(fn (Account $a) => [
            'account_id' => $a->id,
            'name_ar'    => $a->name_ar,
            'balance'    => Money::toPounds($this->reconciliation->ledgerBalance($a->id, $today->toDateString())),
        ])->all();

        $pl = $this->reports->profitAndLoss($monthStart, $today->toDateString());
        $prevPl = $this->reports->profitAndLoss($prev->startOfMonth()->toDateString(), $prev->endOfMonth()->toDateString());
        $ageing = $this->cod->ageing();
        $stock = $this->inventory->summary();
        $payables = $this->purchases->payables();
        $commissionsOwed = -$this->reconciliation->ledgerBalance(Account::forKey('COMMISSIONS_PAYABLE')->id, $today->toDateString());
        $courierOwed = -$this->reconciliation->ledgerBalance(Account::forKey('COURIER_PAYABLE')->id, $today->toDateString());

        return [
            'cash'        => ['accounts' => $cash, 'total' => round(array_sum(array_column($cash, 'balance')), 2)],
            'month'       => [
                'label'         => $today->format('Y-m'),
                'revenue'       => Money::toPounds($pl['total_revenue']),
                'cogs'          => Money::toPounds($pl['total_cogs']),
                'expenses'      => Money::toPounds($pl['total_expenses']),
                'net_profit'    => Money::toPounds($pl['net_profit']),
                'previous_net_profit' => Money::toPounds($prevPl['net_profit']),
            ],
            'owed_to_us'  => [
                'cod_outstanding' => Money::toPounds($ageing['outstanding']),
                'cod_overdue'     => Money::toPounds($ageing['overdue_amount']),
                'cod_overdue_count' => $ageing['overdue_count'],
            ],
            'we_owe'      => [
                'suppliers'   => Money::toPounds($payables['outstanding']),
                'commissions' => Money::toPounds(max(0, $commissionsOwed)),
                'courier'     => Money::toPounds(max(0, $courierOwed)),
            ],
            'inventory'   => ['value' => Money::toPounds($stock['subledger_value'])],
            'attention'   => $this->attention($today, $ageing, $stock),
        ];
    }

    /**
     * @param  array<string, mixed>  $ageing
     * @param  array<string, mixed>  $stock
     * @return array<int, array<string, mixed>>
     */
    private function attention(CarbonImmutable $today, array $ageing, array $stock): array
    {
        $items = [];
        $add = function (string $key, string $severity, ?int $count = null, ?int $amount = null) use (&$items) {
            $items[] = array_filter(['key' => $key, 'severity' => $severity, 'count' => $count, 'amount' => $amount === null ? null : Money::toPounds($amount)], fn ($v) => $v !== null);
        };

        if (! JournalEntry::query()->where('kind', 'OPENING')->exists()) {
            $add('no_opening_balances', 'warning');
        }

        if ($this->settings->salesPostingFrom() === null) {
            $add('posting_off', 'warning');
        }

        // The month just ended is the one to close; look at it and at any older month still open that has activity.
        $last = $today->subMonthNoOverflow();
        $lastClosed = FiscalPeriod::query()->where(['year' => $last->year, 'month' => $last->month, 'status' => PeriodStatusEnum::CLOSED->value])->exists();
        if (! $lastClosed && JournalEntry::query()->whereDate('entry_date', '<=', $last->endOfMonth()->toDateString())->exists()) {
            $add('month_not_closed', 'info', null, null);
            $items[array_key_last($items)]['month'] = $last->format('Y-m');

            $checks = collect($this->checks->forMonth($last->year, $last->month))->where('severity', 'warning')->where('ok', false);
            foreach ($checks as $c) {
                $add('closing_'.$c['key'], 'warning', $c['count'] ?? null, $c['amount'] ?? null);
            }
        }

        // Current month: missing costs and overdue courier money matter right away.
        $current = collect($this->checks->forMonth($today->year, $today->month))->whereIn('key', ['sales_posted', 'costs_complete'])->where('ok', false);
        foreach ($current as $c) {
            $add($c['key'], 'warning', $c['count'] ?? null);
        }

        if ($ageing['overdue_count'] > 0) {
            $add('cod_overdue', 'warning', $ageing['overdue_count'], $ageing['overdue_amount']);
        }
        $expiring = $this->inventory->expiringCount();
        if ($expiring > 0) {
            $add('expiring_stock', 'warning', $expiring);
        }
        if ($stock['difference'] !== 0) {
            $add('inventory_matches', 'warning', null, $stock['difference']);
        }

        return $items;
    }
}
