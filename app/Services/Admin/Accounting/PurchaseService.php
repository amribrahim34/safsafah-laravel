<?php

namespace App\Services\Admin\Accounting;

use App\Models\Account;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly InventoryService $inventory,
        private readonly OrderCostService $orderCosts,
    ) {
    }

    public function paginate(array $filters, int $perPage = 20)
    {
        return Purchase::query()
            ->with(['supplier', 'lines', 'payments', 'paidFrom', 'journalEntry'])
            ->search($filters['search'] ?? null)
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('purchase_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('purchase_date', '<=', $d))
            ->when(($filters['status'] ?? null) === 'voided', fn ($q) => $q->whereNotNull('voided_at'))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->whereNull('voided_at'))
            ->when(($filters['status'] ?? null) === 'unpaid', fn ($q) => $q->whereNull('voided_at')->whereNull('paid_from_account_id')
                ->whereRaw('purchases.total > COALESCE((select sum(amount) from supplier_payments where supplier_payments.purchase_id = purchases.id and voided_at is null), 0)'))
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(int|string $id): Purchase
    {
        return Purchase::query()->with(['supplier', 'lines', 'payments.paidFrom', 'paidFrom', 'journalEntry'])->findOrFail($id);
    }

    /**
     * Records a supplier bill: Dr Inventory / Cr the account it was paid from, or Supplier Payable on credit.
     * STOCK lines join the shelf stock at their cost; ORDER lines are earmarked for one order.
     *
     * @param  array<string, mixed>  $data  money in piastres
     */
    public function create(array $data, ?UploadedFile $attachment, ?int $adminId): Purchase
    {
        $supplier = Supplier::query()->findOrFail($data['supplier_id']);
        $paidFrom = null;

        if (! empty($data['paid_from_account_id'])) {
            $paidFrom = Account::query()->findOrFail($data['paid_from_account_id']);

            if (! $paidFrom->is_cash && $paidFrom->system_key !== 'OWNER_CAPITAL') {
                throw ValidationException::withMessages(['paid_from_account_id' => __('messages.accounting_paid_from_invalid')]);
            }
        }

        $lines = $this->prepareLines($data['lines']);
        $total = array_sum(array_column($lines, 'line_total'));

        $path = $attachment?->store('accounting/purchases', 'local');

        try {
            $purchase = DB::transaction(function () use ($data, $supplier, $paidFrom, $lines, $total, $path, $adminId) {
                $inventoryAccount = Account::forKey('INVENTORY');
                $creditAccount = $paidFrom ?? Account::forKey('SUPPLIER_PAYABLE');

                $entry = $this->ledger->post([
                    'entry_date' => $data['purchase_date'],
                    'memo'       => trim(__('messages.accounting_purchase_memo', ['supplier' => $supplier->name]).($data['invoice_number'] ?? false ? ' #'.$data['invoice_number'] : '')),
                    'kind'       => 'PURCHASE',
                    'lines'      => [
                        ['account_id' => $inventoryAccount->id, 'debit' => $total, 'dimension' => $supplier->name],
                        ['account_id' => $creditAccount->id, 'credit' => $total, 'dimension' => $supplier->name],
                    ],
                ], $adminId);

                $purchase = Purchase::create([
                    'supplier_id'          => $supplier->id,
                    'purchase_date'        => $data['purchase_date'],
                    'invoice_number'       => $data['invoice_number'] ?? null,
                    'total'                => $total,
                    'paid_from_account_id' => $paidFrom?->id,
                    'notes'                => $data['notes'] ?? null,
                    'attachment_path'      => $path,
                    'journal_entry_id'     => $entry->id,
                    'created_by_admin_id'  => $adminId,
                ]);

                foreach ($lines as $line) {
                    $saved = $purchase->lines()->create($line);

                    if ($saved->allocation === PurchaseLine::STOCK) {
                        $this->inventory->receive($saved->product_id, $saved->product_name, $saved->quantity, $saved->line_total, 'PURCHASE_IN', $saved->id, null, $adminId, $saved->expiry_date?->toDateString());
                    }
                }

                return $this->find($purchase->id);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }

        // Goods bought for an order that is already completed can now be charged to it; for a dead order they are stock.
        foreach (collect($lines)->where('allocation', PurchaseLine::ORDER)->pluck('order_id')->unique() as $orderId) {
            try {
                $this->orderCosts->settleIfCompleted((int) $orderId);
                $this->orderCosts->releaseIfDead((int) $orderId);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $purchase;
    }

    /** A payment against a bill left on credit: Dr Supplier Payable / Cr cash, bank or wallet. */
    public function addPayment(Purchase $purchase, array $data, ?int $adminId): SupplierPayment
    {
        return DB::transaction(function () use ($purchase, $data, $adminId) {
            $purchase = Purchase::query()->lockForUpdate()->with('payments')->findOrFail($purchase->id);

            if ($purchase->voided_at) {
                throw ValidationException::withMessages(['purchase' => __('messages.accounting_purchase_void')]);
            }

            if ($purchase->paid_from_account_id) {
                throw ValidationException::withMessages(['purchase' => __('messages.accounting_purchase_already_paid')]);
            }

            if ($data['amount'] > $purchase->outstanding()) {
                throw ValidationException::withMessages(['amount' => __('messages.accounting_payment_exceeds_outstanding')]);
            }

            $paidFrom = Account::query()->findOrFail($data['paid_from_account_id']);
            if (! $paidFrom->is_cash && $paidFrom->system_key !== 'OWNER_CAPITAL') {
                throw ValidationException::withMessages(['paid_from_account_id' => __('messages.accounting_paid_from_invalid')]);
            }

            $entry = $this->ledger->post([
                'entry_date' => $data['payment_date'],
                'memo'       => __('messages.accounting_supplier_payment_memo', ['supplier' => $purchase->supplier->name]),
                'kind'       => 'SUPPLIER_PAYMENT',
                'lines'      => [
                    ['account_id' => Account::forKey('SUPPLIER_PAYABLE')->id, 'debit' => $data['amount'], 'dimension' => $purchase->supplier->name],
                    ['account_id' => $paidFrom->id, 'credit' => $data['amount']],
                ],
            ], $adminId);

            return $purchase->payments()->create([
                'amount'               => $data['amount'],
                'paid_from_account_id' => $paidFrom->id,
                'payment_date'         => $data['payment_date'],
                'reference'            => $data['reference'] ?? null,
                'journal_entry_id'     => $entry->id,
                'created_by_admin_id'  => $adminId,
            ]);
        });
    }

    public function voidPayment(SupplierPayment $payment, ?string $date, ?int $adminId): SupplierPayment
    {
        return DB::transaction(function () use ($payment, $date, $adminId) {
            $payment = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->voided_at) {
                throw ValidationException::withMessages(['payment' => __('messages.accounting_payment_already_void')]);
            }

            $this->ledger->reverse($payment->journalEntry, $date, null, $adminId);
            $payment->update(['voided_at' => now()]);

            return $payment;
        });
    }

    /** Reverses the bill and takes its stock back. Payments must be voided first. */
    public function void(Purchase $purchase, ?string $date, ?int $adminId): Purchase
    {
        return DB::transaction(function () use ($purchase, $date, $adminId) {
            $purchase = Purchase::query()->lockForUpdate()->with(['lines', 'payments'])->findOrFail($purchase->id);

            if ($purchase->voided_at) {
                throw ValidationException::withMessages(['purchase' => __('messages.accounting_purchase_void')]);
            }

            if ($purchase->payments->whereNull('voided_at')->isNotEmpty()) {
                throw ValidationException::withMessages(['purchase' => __('messages.accounting_purchase_has_payments')]);
            }

            if ($purchase->lines->whereNotNull('consumed_at')->isNotEmpty()) {
                throw ValidationException::withMessages(['purchase' => __('messages.accounting_purchase_consumed')]);
            }

            foreach ($purchase->lines->where('allocation', PurchaseLine::STOCK) as $line) {
                $this->inventory->reverseReceipt($line, $adminId);
            }

            $this->ledger->reverse($purchase->journalEntry, $date, null, $adminId);
            $purchase->update(['voided_at' => now()]);

            return $this->find($purchase->id);
        });
    }

    /**
     * What each supplier is still owed, from bills left on credit that are not fully paid.
     *
     * @return array{rows: array<int, array<string, mixed>>, outstanding: int}
     */
    public function payables(): array
    {
        $purchases = Purchase::query()
            ->with(['supplier', 'payments'])
            ->whereNull('voided_at')
            ->whereNull('paid_from_account_id')
            ->get()
            ->filter(fn (Purchase $p) => $p->outstanding() > 0);

        $rows = $purchases->groupBy('supplier_id')->map(function ($group) {
            return [
                'supplier_id'   => $group->first()->supplier_id,
                'supplier_name' => $group->first()->supplier->name,
                'bills_count'   => $group->count(),
                'oldest_date'   => $group->min('purchase_date')?->toDateString(),
                'outstanding'   => $group->sum(fn (Purchase $p) => $p->outstanding()),
            ];
        })->sortByDesc('outstanding')->values()->all();

        return ['rows' => $rows, 'outstanding' => array_sum(array_column($rows, 'outstanding'))];
    }

    /**
     * @param  array<int, array<string, mixed>>  $input
     * @return array<int, array<string, mixed>>
     */
    private function prepareLines(array $input): array
    {
        $products = Product::query()->whereIn('id', array_column($input, 'product_id'))->get()->keyBy('id');
        $orderIds = array_filter(array_map('intval', array_column($input, 'order_id')));
        $orders = $orderIds ? Order::query()->whereIn('id', $orderIds)->pluck('id')->all() : [];

        $lines = [];
        foreach ($input as $index => $line) {
            $product = $products[$line['product_id']] ?? null;
            if (! $product) {
                throw ValidationException::withMessages(["lines.{$index}.product_id" => __('messages.accounting_product_required')]);
            }

            $allocation = $line['allocation'] ?? PurchaseLine::STOCK;
            $orderId = $allocation === PurchaseLine::ORDER ? (int) ($line['order_id'] ?? 0) : null;

            if ($allocation === PurchaseLine::ORDER && ! in_array($orderId, $orders, true)) {
                throw ValidationException::withMessages(["lines.{$index}.order_id" => __('messages.accounting_order_required')]);
            }

            $lines[] = [
                'product_id'   => $product->id,
                'product_name' => $this->inventory->productName($product),
                'quantity'     => (int) $line['quantity'],
                'unit_cost'    => (int) $line['unit_cost'],
                'line_total'   => (int) $line['quantity'] * (int) $line['unit_cost'],
                'expiry_date'  => $line['expiry_date'] ?? null,
                'allocation'   => $allocation,
                'order_id'     => $orderId,
            ];
        }

        return $lines;
    }
}
