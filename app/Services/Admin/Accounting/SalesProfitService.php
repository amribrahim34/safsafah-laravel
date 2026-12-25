<?php

namespace App\Services\Admin\Accounting;

use App\Models\CollaboratorCommission;
use App\Models\Order;
use App\Models\OrderBox;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\OrderRevenue;
use App\Models\Shipment;
use App\Support\GiftBoxes;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Profit of completed orders, worked out from what was booked for each (revenue, cost of goods, the courier's fee and
 * the collaborator's commission). All amounts are piastres.
 *
 * Profit of an order = revenue after discounts (shipping included) - cost of goods - courier fee - commission.
 * An order with an item that has no cost yet is flagged: its profit is overstated until the purchase is recorded.
 */
class SalesProfitService
{
    /** @return array<string, mixed> */
    public function summary(string $from, string $to): array
    {
        $revenues = $this->revenues($from, $to)->get();
        $rows = $this->enrich($revenues);

        $sum = fn (string $key) => (int) collect($rows)->sum($key);
        $net = $sum('net_revenue');
        $profit = $sum('profit');

        return [
            'from'                => $from,
            'to'                  => $to,
            'orders_count'        => count($rows),
            'sales'               => $sum('sales'),
            'discounts'           => $sum('discounts'),
            'shipping_income'     => $sum('shipping_income'),
            'net_revenue'         => $net,
            'cogs'                => $sum('cogs'),
            'shipping_cost'       => $sum('shipping_cost'),
            'commission'          => $sum('commission'),
            'packaging_cost'      => $sum('packaging_cost'),
            'profit'              => $profit,
            'margin'              => $net > 0 ? round($profit / $net * 100, 1) : 0.0,
            'orders_missing_cost' => collect($rows)->where('cost_complete', false)->count(),
        ];
    }

    /** @return array{rows:array<int,array<string,mixed>>, meta:array<string,int>} */
    public function orders(string $from, string $to, ?string $search, bool $onlyMissing, int $page, int $perPage = 25): array
    {
        $query = $this->revenues($from, $to)
            ->when($search, fn ($q) => $q->whereIn('order_id', Order::query()->search($search)->select('orders.id')));

        $all = $this->enrich($query->get());
        $rows = collect($all)->when($onlyMissing, fn (Collection $c) => $c->where('cost_complete', false))->values();
        $total = $rows->count();

        return [
            'rows' => $rows->slice(($page - 1) * $perPage, $perPage)->values()->all(),
            'meta' => ['current_page' => $page, 'last_page' => max(1, (int) ceil($total / $perPage)), 'total' => $total],
        ];
    }

    /**
     * Profit per product: what the units sold for (before order-level discounts and shipping) against what they cost.
     *
     * @return array{rows:array<int,array<string,mixed>>, total_revenue:int, total_cost:int, total_profit:int}
     */
    public function products(string $from, string $to): array
    {
        $orderIds = $this->revenues($from, $to)->pluck('order_id');
        $byProduct = [];

        foreach ($orderIds->chunk(500) as $chunk) {
            $costs = OrderCost::query()->active()->whereIn('order_id', $chunk)->get()->keyBy('order_item_id');

            foreach (OrderItem::query()->with('product:id,name_ar,name_en')->whereIn('order_id', $chunk)->get() as $item) {
                $key = $item->product_id ?? 0;
                $byProduct[$key] ??= [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product ? ($item->product->name_ar ?: $item->product->name_en) : '—',
                    'quantity' => 0, 'revenue' => 0, 'cost' => 0, 'items_missing_cost' => 0,
                ];

                $cost = $costs->get($item->id);
                $byProduct[$key]['quantity'] += $item->quantity;
                $byProduct[$key]['revenue'] += \App\Support\Money::toPiastres($item->total);
                $byProduct[$key]['cost'] += $cost?->total_cost ?? 0;
                $byProduct[$key]['items_missing_cost'] += $cost ? 0 : 1;
            }
        }

        $rows = collect($byProduct)->map(function (array $r) {
            $r['profit'] = $r['revenue'] - $r['cost'];
            $r['margin'] = $r['revenue'] > 0 ? round($r['profit'] / $r['revenue'] * 100, 1) : 0.0;

            return $r;
        })->sortByDesc('profit')->values();

        return [
            'rows'          => $rows->all(),
            'total_revenue' => (int) $rows->sum('revenue'),
            'total_cost'    => (int) $rows->sum('cost'),
            'total_profit'  => (int) $rows->sum('profit'),
        ];
    }

    private function revenues(string $from, string $to)
    {
        return OrderRevenue::query()->active()->whereBetween('entry_date', [$from, $to])->orderByDesc('entry_date')->orderByDesc('id');
    }

    /**
     * @param  Collection<int, OrderRevenue>  $revenues
     * @return array<int, array<string, mixed>>
     */
    private function enrich(Collection $revenues): array
    {
        $out = [];

        foreach ($revenues->chunk(500) as $chunk) {
            $ids = $chunk->pluck('order_id');
            $costs = OrderCost::query()->active()->whereIn('order_id', $ids)->selectRaw('order_id, SUM(total_cost) as cost, COUNT(*) as costed')->groupBy('order_id')->get()->keyBy('order_id');
            $items = OrderItem::query()->whereIn('order_id', $ids)->selectRaw('order_id, COUNT(*) as items')->groupBy('order_id')->get()->keyBy('order_id');
            $shipping = Shipment::query()->whereIn('order_id', $ids)->where(fn ($q) => $q->whereNull('cost_currency')->orWhereIn('cost_currency', ['EGP', 'egp']))->get()->groupBy('order_id');
            $commissions = CollaboratorCommission::query()->whereIn('order_id', $ids)->whereIn('status', ['APPROVED', 'PAID'])->get()->groupBy('order_id');

            $packaging = GiftBoxes::ready()
                ? OrderBox::query()->whereIn('order_id', $ids)->selectRaw('order_id, SUM(packaging_cost) as cost')->groupBy('order_id')->pluck('cost', 'order_id')
                : collect();

            foreach ($chunk as $revenue) {
                $cost = $costs->get($revenue->order_id);
                $itemCount = (int) ($items->get($revenue->order_id)->items ?? 0);
                $costed = (int) ($cost->costed ?? 0);
                $ship = (int) round($shipping->get($revenue->order_id, collect())->sum(fn ($s) => \App\Support\Money::toPiastres($s->cost)));
                $comm = (int) $commissions->get($revenue->order_id, collect())->sum(fn ($c) => \App\Support\Money::toPiastres($c->amount));
                $net = $revenue->netRevenue();
                $cogs = (int) ($cost->cost ?? 0);
                $wrap = Money::toPiastres($packaging->get($revenue->order_id, 0));

                $out[] = [
                    'order_id'        => $revenue->order_id,
                    'date'            => $revenue->entry_date->toDateString(),
                    'payment_method'  => $revenue->payment_method,
                    'sales'           => $revenue->sales,
                    'discounts'       => $revenue->discounts,
                    'shipping_income' => $revenue->shipping_income,
                    'net_revenue'     => $net,
                    'cogs'            => $cogs,
                    'shipping_cost'   => $ship,
                    'commission'      => $comm,
                    'packaging_cost'  => $wrap,
                    'profit'          => $net - $cogs - $ship - $comm - $wrap,
                    'cost_complete'   => $itemCount > 0 && $costed >= $itemCount,
                    'items'           => $itemCount,
                    'items_costed'    => $costed,
                ];
            }
        }

        return $out;
    }
}
