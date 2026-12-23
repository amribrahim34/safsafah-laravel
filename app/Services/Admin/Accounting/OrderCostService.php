<?php

namespace App\Services\Admin\Accounting;

use App\Enums\OrderStatusEnum;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderItem;
use App\Models\OrderRevenue;
use App\Models\PurchaseLine;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Works out what a completed order's products cost and moves that out of Inventory into Cost of goods sold.
 *
 * An item is costed from goods bought for this very order first, then from shelf stock at average cost. An item
 * that cannot be fully covered is left alone (nothing is posted for it) and shows up as "missing cost" until the
 * purchase is recorded and the order is settled again. Settling twice never costs an item twice.
 */
class OrderCostService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly InventoryService $inventory,
        private readonly PeriodService $periods,
    ) {
    }

    /**
     * @return array{costed:int, missing:int}  items costed by this call, and items still without a cost
     */
    public function settle(Order $order, CarbonInterface $date): array
    {
        $date = $this->openDate($date);
        $costed = 0;
        $missing = 0;

        foreach ($order->items()->with('product')->get() as $item) {
            if (OrderCost::query()->active()->where('order_item_id', $item->id)->exists()) {
                continue;
            }

            $done = DB::transaction(fn () => $this->costItem($order, $item, $date));
            $done ? $costed++ : $missing++;
        }

        return compact('costed', 'missing');
    }

    /** Settles an order only if it is currently booked as revenue. Used when a purchase for it arrives late. */
    public function settleIfCompleted(int $orderId): void
    {
        $revenue = OrderRevenue::query()->active()->where('order_id', $orderId)->first();
        $order = $revenue ? Order::query()->find($orderId) : null;

        if ($order) {
            $this->settle($order, $revenue->entry_date);
        }
    }

    /** The order stopped being completed: its cost entries are reversed and the goods go back on the shelf. */
    public function reverse(Order $order, CarbonInterface $date): void
    {
        $date = $this->openDate($date);

        foreach (OrderCost::query()->active()->where('order_id', $order->id)->get() as $cost) {
            DB::transaction(function () use ($cost, $date) {
                if ($cost->journal_entry_id) {
                    $this->ledger->reverse(JournalEntry::query()->findOrFail($cost->journal_entry_id), $date, __('messages.accounting_cogs_reversal_memo', ['order' => $cost->order_id]));
                }

                if ($cost->product_id && $cost->quantity > 0) {
                    // Goods bought for this order never sat on the shelf, so the return has to say their date.
                    $expiry = $cost->source === 'ORDER_PURCHASE'
                        ? PurchaseLine::query()->where(['order_id' => $cost->order_id, 'product_id' => $cost->product_id])->whereNotNull('consumed_at')->min('expiry_date')
                        : null;
                    $this->inventory->receive($cost->product_id, optional(OrderItem::query()->with('product')->find($cost->order_item_id)?->product)->name_ar ?: "#{$cost->product_id}", $cost->quantity, $cost->total_cost, 'SALE_RETURN', null, null, null, $expiry ? substr($expiry, 0, 10) : null);
                }

                $cost->update(['reversed_at' => now()]);
            });
        }
    }

    /**
     * Goods bought for an order that will not happen are physically with us, so they join the shelf stock.
     * Their value already sits in the Inventory account: nothing is posted.
     */
    public function releaseIfDead(int $orderId): void
    {
        $dead = [OrderStatusEnum::CANCELED->value, OrderStatusEnum::REFUNDED->value, OrderStatusEnum::FAILED->value];

        DB::transaction(function () use ($orderId, $dead) {
            if (! Order::query()->whereKey($orderId)->whereIn('status', $dead)->exists()) {
                return;
            }

            $lines = PurchaseLine::query()
                ->where('allocation', PurchaseLine::ORDER)
                ->where('order_id', $orderId)
                ->whereNotNull('product_id')
                ->whereNull('consumed_at')
                ->whereHas('purchase', fn ($q) => $q->whereNull('voided_at'))
                ->lockForUpdate()
                ->get();

            foreach ($lines as $line) {
                $line->update(['allocation' => PurchaseLine::STOCK]);
                $this->inventory->receive($line->product_id, $line->product_name, $line->quantity, $line->line_total, 'ORDER_RELEASE', $line->id, null, null, $line->expiry_date?->toDateString());
            }
        });
    }

    private function costItem(Order $order, OrderItem $item, CarbonInterface $date): bool
    {
        if (! $item->product_id || $item->quantity < 1) {
            return false;
        }

        $name = $this->inventory->productName($item->product ?? new \App\Models\Product(['id' => $item->product_id]));
        $remaining = (int) $item->quantity;

        // 1. Goods bought for this order.
        $taken = [];
        $orderQty = 0;
        $orderValue = 0;
        $leftover = [];

        $lines = PurchaseLine::query()
            ->where('allocation', PurchaseLine::ORDER)
            ->where('order_id', $order->id)
            ->where('product_id', $item->product_id)
            ->whereNull('consumed_at')
            ->whereHas('purchase', fn ($q) => $q->whereNull('voided_at'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($lines as $line) {
            if ($remaining <= 0) {
                break;
            }
            $use = min($line->quantity, $remaining);
            $value = $use === $line->quantity ? $line->line_total : (int) round($line->unit_cost * $use);
            $taken[] = $line;
            $orderQty += $use;
            $orderValue += $value;
            $remaining -= $use;

            if ($use < $line->quantity) {
                $leftover[] = [$line->quantity - $use, $line->line_total - $value, $line->id];
            }
        }

        // 2. Shelf stock for whatever is left.
        $fromShelf = min($remaining, $this->inventory->available($item->product_id));

        if ($remaining - $fromShelf > 0) {
            return false; // not fully covered: leave it for when the purchase is recorded
        }

        foreach ($taken as $line) {
            $line->update(['consumed_at' => now()]);
        }
        foreach ($leftover as [$qty, $value, $lineId]) {
            $this->inventory->receive($item->product_id, $name, $qty, $value, 'ORDER_LEFTOVER', $lineId, null, null, $lines->firstWhere('id', $lineId)->expiry_date?->toDateString());
        }

        $shelfValue = 0;
        $movement = null;
        if ($fromShelf > 0) {
            $issued = $this->inventory->issue($item->product_id, $name, $fromShelf, $order->id);
            $shelfValue = $issued['value'];
            $movement = $issued['movement'];
        }

        $total = $orderValue + $shelfValue;
        $cost = OrderCost::create([
            'order_id'      => $order->id,
            'order_item_id' => $item->id,
            'product_id'    => $item->product_id,
            'quantity'      => $item->quantity,
            'total_cost'    => $total,
            'source'        => $orderQty > 0 && $fromShelf > 0 ? 'MIXED' : ($orderQty > 0 ? 'ORDER_PURCHASE' : 'STOCK'),
        ]);

        if ($total > 0) {
            $entry = $this->ledger->post([
                'entry_date'  => $date,
                'memo'        => __('messages.accounting_cogs_memo', ['order' => $order->id, 'product' => $name]),
                'kind'        => 'COGS',
                'source_type' => 'order',
                'source_id'   => $order->id,
                'event'       => 'COGS:'.$cost->id,
                'lines'       => [
                    ['account_id' => Account::forKey('COGS')->id, 'debit' => $total, 'dimension' => 'order:'.$order->id],
                    ['account_id' => Account::forKey('INVENTORY')->id, 'credit' => $total, 'dimension' => 'order:'.$order->id],
                ],
            ]);
            $cost->update(['journal_entry_id' => $entry->id]);
            $movement?->update(['journal_entry_id' => $entry->id]);
        }

        return true;
    }

    /** The wanted date, or today when that month is already closed. */
    private function openDate(CarbonInterface|string $date): CarbonInterface
    {
        $date = \Carbon\CarbonImmutable::parse($date);

        return $this->periods->isClosed($date) ? now() : $date;
    }
}
