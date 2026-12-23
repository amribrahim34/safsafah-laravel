<?php

namespace App\Services\Admin\Accounting;

use App\Models\Account;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\PurchaseLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shelf stock at weighted-average cost. Every change to a balance writes a movement, so the stock of
 * any product can be explained line by line. Callers run inside their own transaction.
 */
class InventoryService
{
    public function __construct(private readonly LedgerService $ledger)
    {
    }

    /** Stock coming in at a known cost (a purchase, or opening stock). */
    public function receive(int $productId, string $productName, int $quantity, int $totalValue, string $type, ?int $purchaseLineId = null, ?string $memo = null, ?int $adminId = null, ?string $expiryDate = null): InventoryMovement
    {
        $balance = $this->lockedBalance($productId, $productName);
        $balance->update([
            'product_name' => $productName,
            'quantity'     => $balance->quantity + $quantity,
            'total_value'  => $balance->total_value + $totalValue,
        ]);

        return InventoryMovement::create([
            'product_id'          => $productId,
            'type'                => $type,
            'quantity'            => $quantity,
            'total_value'         => $totalValue,
            'expiry_date'         => $expiryDate,
            'purchase_line_id'    => $purchaseLineId,
            'memo'                => $memo,
            'created_by_admin_id' => $adminId,
        ]);
    }

    /**
     * Takes back stock a voided purchase added. Refused when some of it has already left the shelf,
     * because the books would then no longer agree with what is physically there.
     */
    public function reverseReceipt(PurchaseLine $line, ?int $adminId = null): void
    {
        $balance = $this->lockedBalance($line->product_id, $line->product_name);

        if ($balance->quantity < $line->quantity) {
            throw ValidationException::withMessages(['purchase' => __('messages.accounting_stock_already_used', ['product' => $line->product_name])]);
        }

        $balance->update([
            'quantity'    => $balance->quantity - $line->quantity,
            'total_value' => $balance->total_value - $line->line_total,
        ]);

        InventoryMovement::create([
            'product_id'          => $line->product_id,
            'type'                => 'PURCHASE_VOID',
            'quantity'            => -$line->quantity,
            'total_value'         => -$line->line_total,
            'purchase_line_id'    => $line->id,
            'created_by_admin_id' => $adminId,
        ]);
    }

    /**
     * Stock leaving the shelf for a sale, valued at average cost. The caller checks there is enough.
     *
     * @return array{value:int, movement:InventoryMovement}
     */
    public function issue(int $productId, string $productName, int $quantity, ?int $orderId = null): array
    {
        $balance = $this->lockedBalance($productId, $productName);
        $value = $quantity >= $balance->quantity ? $balance->total_value : (int) round($balance->averageCost() * $quantity);

        $balance->update([
            'quantity'    => $balance->quantity - $quantity,
            'total_value' => $balance->total_value - $value,
        ]);

        $movement = InventoryMovement::create([
            'product_id'  => $productId,
            'type'        => 'SALE_OUT',
            'quantity'    => -$quantity,
            'total_value' => -$value,
            'order_id'    => $orderId,
        ]);

        return ['value' => $value, 'movement' => $movement];
    }

    /** How many units are on the shelf right now. */
    public function available(int $productId): int
    {
        return (int) InventoryBalance::query()->where('product_id', $productId)->value('quantity');
    }

    /**
     * Stock already on the shelf when the books start. Subledger only: its value is part of the inventory
     * figure typed into the opening balances, so no journal entry is posted here.
     */
    public function openingStock(int $productId, int $quantity, int $unitCost, ?int $adminId, ?string $expiryDate = null): InventoryMovement
    {
        $product = Product::query()->findOrFail($productId);

        return DB::transaction(fn () => $this->receive(
            $productId, $this->productName($product), $quantity, $quantity * $unitCost, 'OPENING_STOCK', null, null, $adminId, $expiryDate,
        ));
    }

    /**
     * A stock-count correction. Fewer units than the books say are written off at average cost; more
     * units are brought in at the cost given. The difference goes to the "Inventory adjustments" expense.
     *
     * @param  int  $delta  units to add (positive) or remove (negative)
     */
    public function adjust(int $productId, int $delta, ?int $unitCost, string $date, ?string $memo, ?int $adminId, ?string $expiryDate = null): InventoryMovement
    {
        $product = Product::query()->findOrFail($productId);

        return DB::transaction(function () use ($product, $delta, $unitCost, $date, $memo, $adminId, $expiryDate) {
            $name = $this->productName($product);
            $balance = $this->lockedBalance($product->id, $name);

            if ($delta < 0) {
                $remove = -$delta;
                if ($balance->quantity < $remove) {
                    throw ValidationException::withMessages(['quantity' => __('messages.accounting_stock_not_enough', ['product' => $name, 'available' => $balance->quantity])]);
                }
                // Taking the last unit takes the whole remaining value, so no stray piastres stay behind.
                $value = $remove === $balance->quantity ? $balance->total_value : (int) round($balance->averageCost() * $remove);
                $valueDelta = -$value;
            } else {
                if (! $unitCost) {
                    throw ValidationException::withMessages(['unit_cost' => __('messages.accounting_unit_cost_required')]);
                }
                $valueDelta = $delta * $unitCost;
            }

            $entryId = null;
            if ($valueDelta !== 0) {
                $inventory = Account::forKey('INVENTORY');
                $adjustment = Account::forKey('INVENTORY_ADJUSTMENT');
                $amount = abs($valueDelta);

                $entryId = $this->ledger->post([
                    'entry_date' => $date,
                    'memo'       => $memo ?: __('messages.accounting_stock_adjustment_memo', ['product' => $name]),
                    'kind'       => 'ADJUSTMENT',
                    'lines'      => $valueDelta < 0
                        ? [['account_id' => $adjustment->id, 'debit' => $amount], ['account_id' => $inventory->id, 'credit' => $amount]]
                        : [['account_id' => $inventory->id, 'debit' => $amount], ['account_id' => $adjustment->id, 'credit' => $amount]],
                ], $adminId)->id;
            }

            $balance->update(['quantity' => $balance->quantity + $delta, 'total_value' => $balance->total_value + $valueDelta]);

            return InventoryMovement::create([
                'product_id'          => $product->id,
                'type'                => 'ADJUSTMENT',
                'quantity'            => $delta,
                'total_value'         => $valueDelta,
                'expiry_date'         => $delta > 0 ? $expiryDate : null,
                'journal_entry_id'    => $entryId,
                'memo'                => $memo,
                'created_by_admin_id' => $adminId,
            ]);
        });
    }

    /**
     * Stock value per product, set against what the ledger's Inventory account says. Value bought for a
     * specific order and not yet charged to it sits in the ledger too, so it is counted on the subledger side.
     *
     * @return array<string, mixed>
     */
    public function summary(?string $search = null): array
    {
        $balances = InventoryBalance::query()
            ->when($search, fn ($q) => $q->where('product_name', 'like', "%{$search}%"))
            ->orderBy('product_name')
            ->get();

        $all = InventoryBalance::query();
        $poolValue = (int) $all->sum('total_value');

        $earmarked = (int) PurchaseLine::query()
            ->where('allocation', PurchaseLine::ORDER)
            ->whereNull('consumed_at')
            ->whereHas('purchase', fn ($q) => $q->whereNull('voided_at'))
            ->sum('line_total');

        $inventory = Account::query()->where('system_key', 'INVENTORY')->first();
        $ledger = $inventory
            ? (int) JournalLine::query()->where('account_id', $inventory->id)->sum('debit') - (int) JournalLine::query()->where('account_id', $inventory->id)->sum('credit')
            : 0;

        $lots = $this->lots($balances->pluck('product_id')->all());

        return [
            'rows' => $balances->map(fn (InventoryBalance $b) => [
                'product_id'     => $b->product_id,
                'product_name'   => $b->product_name,
                'quantity'       => $b->quantity,
                'avg_cost'       => $b->averageCost(),
                'inventory_value' => $b->total_value,
                'lots'           => $lots[$b->product_id] ?? [],
                'nearest_expiry' => $lots[$b->product_id][0]['expiry_date'] ?? null,
            ])->values()->all(),
            'total_quantity'  => (int) $all->sum('quantity'),
            'pool_value'      => $poolValue,
            'earmarked_value' => $earmarked,
            'subledger_value' => $poolValue + $earmarked,
            'ledger_balance'  => $ledger,
            'difference'      => $ledger - ($poolValue + $earmarked),
        ];
    }

    /** How many products on the shelf have units expiring within the warning window (or already expired). */
    public function expiringCount(): int
    {
        $limit = now()->addMonthsNoOverflow(ExpiryLots::WARNING_MONTHS)->toDateString();
        $ids = InventoryBalance::query()->where('quantity', '>', 0)->pluck('product_id')->all();

        return collect($this->lots($ids))
            ->filter(fn (array $lots) => isset($lots[0]['expiry_date']) && $lots[0]['expiry_date'] <= $limit)
            ->count();
    }

    /** Corrects the date on stock that came in. Dates do not affect the books. */
    public function setExpiry(InventoryMovement $movement, ?string $expiryDate): void
    {
        $incoming = $movement->quantity > 0 && ($movement->type === 'SALE_RETURN' || in_array($movement->type, ExpiryLots::RECEIPTS, true));

        if (! $incoming) {
            throw ValidationException::withMessages(['expiry_date' => __('messages.accounting_expiry_not_editable')]);
        }

        DB::transaction(function () use ($movement, $expiryDate) {
            $movement->update(['expiry_date' => $expiryDate]);

            if ($movement->purchase_line_id) {
                $this->setLineExpiry(PurchaseLine::query()->findOrFail($movement->purchase_line_id), $expiryDate);
            }
        });
    }

    /** The same correction made on a purchase line, carried to any stock it brought in. */
    public function setLineExpiry(PurchaseLine $line, ?string $expiryDate): void
    {
        DB::transaction(function () use ($line, $expiryDate) {
            $line->update(['expiry_date' => $expiryDate]);
            InventoryMovement::query()->where('purchase_line_id', $line->id)->where('quantity', '>', 0)->update(['expiry_date' => $expiryDate]);
        });
    }

    /**
     * @param  array<int, int>  $productIds
     * @return array<int, array<int, array{expiry_date:?string, quantity:int, movement_id:int}>>
     */
    private function lots(array $productIds): array
    {
        return InventoryMovement::query()
            ->whereIn('product_id', $productIds)
            ->orderBy('id')
            ->toBase()
            ->get(['id', 'product_id', 'type', 'quantity', 'expiry_date', 'purchase_line_id'])
            ->groupBy('product_id')
            ->map(fn ($movements) => ExpiryLots::fromMovements($movements->map(fn ($m) => (array) $m)))
            ->all();
    }

    public function movements(int $productId, int $perPage = 20)
    {
        return InventoryMovement::query()->where('product_id', $productId)->orderByDesc('id')->paginate($perPage);
    }

    private function lockedBalance(?int $productId, string $name): InventoryBalance
    {
        if (! $productId) {
            throw ValidationException::withMessages(['product_id' => __('messages.accounting_product_required')]);
        }

        InventoryBalance::query()->firstOrCreate(['product_id' => $productId], ['product_name' => $name, 'quantity' => 0, 'total_value' => 0]);

        return InventoryBalance::query()->where('product_id', $productId)->lockForUpdate()->firstOrFail();
    }

    public function productName(Product $product): string
    {
        return $product->name_ar ?: ($product->name_en ?: "#{$product->id}");
    }
}
