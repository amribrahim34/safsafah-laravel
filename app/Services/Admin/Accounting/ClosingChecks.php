<?php

namespace App\Services\Admin\Accounting;

use App\Enums\OrderStatusEnum;
use App\Models\Account;
use App\Models\JournalLine;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\OrderRevenue;
use App\Models\Purchase;
use Carbon\CarbonImmutable;

/**
 * The month-end checks beyond "debits equal credits". A warning does not stop the close but has to be accepted by
 * the owner, so nothing is skipped by accident. All amounts are piastres.
 */
class ClosingChecks
{
    public function __construct(
        private readonly SalesProfitService $profit,
        private readonly CodService $cod,
        private readonly ReconciliationService $reconciliation,
        private readonly AccountingSettings $settings,
        private readonly InventoryService $inventory,
    ) {
    }

    /** @return array<int, array<string, mixed>> */
    public function forMonth(int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, $month, 1)->startOfDay();
        $end = $start->endOfMonth();
        $endDate = $end->toDateString();
        $from = $this->settings->salesPostingFrom();

        // 1. Orders completed in the month that never reached the books (only meaningful once posting has started).
        $unposted = 0;
        if ($from !== null && $from <= $endDate) {
            $unposted = Order::query()
                ->where('status', OrderStatusEnum::COMPLETED->value)
                ->whereBetween('updated_at', [max($start->toDateString(), $from).' 00:00:00', $endDate.' 23:59:59'])
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_revenues')->whereColumn('order_revenues.order_id', 'orders.id'))
                ->count();
        }

        // 2. Booked orders with an item that has no cost.
        $missing = 0;
        $orderIds = OrderRevenue::query()->active()->whereBetween('entry_date', [$start->toDateString(), $endDate])->pluck('order_id');
        foreach ($orderIds->chunk(500) as $chunk) {
            $items = OrderItem::query()->whereIn('order_id', $chunk)->selectRaw('order_id, COUNT(*) as n')->groupBy('order_id')->pluck('n', 'order_id');
            $costed = OrderCost::query()->active()->whereIn('order_id', $chunk)->selectRaw('order_id, COUNT(*) as n')->groupBy('order_id')->pluck('n', 'order_id');
            foreach ($items as $orderId => $n) {
                $missing += ((int) ($costed[$orderId] ?? 0)) < (int) $n ? 1 : 0;
            }
        }

        // 3. Money the courier has held for too long.
        $ageing = $this->cod->ageing($endDate);

        // 4. Cash accounts compared with reality.
        $unresolved = $this->reconciliation->unresolved($year, $month);

        // 5. Stock detail against the books.
        $stock = $this->inventory->summary();

        // 6. For awareness: what is still owed to suppliers and to collaborators at month end.
        $supplierOwed = $this->supplierOwed($endDate);
        $commissionsOwed = -$this->reconciliation->ledgerBalance(Account::forKey('COMMISSIONS_PAYABLE')->id, $endDate);

        return [
            ['key' => 'sales_posted', 'severity' => 'warning', 'ok' => $unposted === 0, 'count' => $unposted, 'detail' => null],
            ['key' => 'costs_complete', 'severity' => 'warning', 'ok' => $missing === 0, 'count' => $missing, 'detail' => null],
            ['key' => 'cod_not_overdue', 'severity' => 'warning', 'ok' => $ageing['overdue_count'] === 0, 'count' => $ageing['overdue_count'], 'amount' => $ageing['overdue_amount'], 'detail' => null],
            ['key' => 'cash_reconciled', 'severity' => 'warning', 'ok' => $unresolved === [], 'count' => count($unresolved), 'accounts' => array_column($unresolved, 'account'), 'detail' => null],
            ['key' => 'inventory_matches', 'severity' => 'warning', 'ok' => $stock['difference'] === 0, 'amount' => $stock['difference'], 'detail' => null],
            ['key' => 'supplier_owed', 'severity' => 'info', 'ok' => true, 'amount' => $supplierOwed['amount'], 'count' => $supplierOwed['count'], 'detail' => null],
            ['key' => 'commissions_owed', 'severity' => 'info', 'ok' => true, 'amount' => max(0, $commissionsOwed), 'detail' => null],
        ];
    }

    /**
     * The balances a closed month keeps, so a later change is visible next to what was true at close.
     *
     * @return array<string, int>
     */
    public function balances(string $asOf): array
    {
        $balance = fn (string $key) => $this->reconciliation->ledgerBalance(Account::forKey($key)->id, $asOf);

        $cash = 0;
        foreach (Account::query()->where('is_cash', true)->pluck('id') as $id) {
            $cash += $this->reconciliation->ledgerBalance($id, $asOf);
        }

        return [
            'cash'                => $cash,
            'cod_receivable'      => $balance('COD_RECEIVABLE'),
            'inventory'           => $balance('INVENTORY'),
            'supplier_payable'    => -$balance('SUPPLIER_PAYABLE'),
            'commissions_payable' => -$balance('COMMISSIONS_PAYABLE'),
            'courier_payable'     => -$balance('COURIER_PAYABLE'),
        ];
    }

    /** @return array{amount:int, count:int} */
    private function supplierOwed(string $asOf): array
    {
        $bills = Purchase::query()->whereNull('voided_at')->whereDate('purchase_date', '<=', $asOf)->with('payments')->get()->filter(fn (Purchase $p) => $p->outstanding() > 0);

        return ['amount' => (int) $bills->sum(fn (Purchase $p) => $p->outstanding()), 'count' => $bills->count()];
    }
}
