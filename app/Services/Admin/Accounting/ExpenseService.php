<?php

namespace App\Services\Admin\Accounting;

use App\Enums\AccountTypeEnum;
use App\Models\Account;
use App\Models\Expense;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    public function __construct(private readonly LedgerService $ledger)
    {
    }

    public function paginate(array $filters, int $perPage = 20)
    {
        return Expense::query()
            ->with(['account', 'paidFrom', 'journalEntry'])
            ->search($filters['search'] ?? null)
            ->when($filters['account_id'] ?? null, fn ($q, $id) => $q->where('account_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('expense_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('expense_date', '<=', $d))
            ->when(($filters['status'] ?? null) === 'voided', fn ($q) => $q->whereNotNull('voided_at'))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->whereNull('voided_at'))
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Saves the expense and posts: Dr expense account / Cr the account it was paid from.
     * $data['amount'] is integer piastres.
     */
    public function create(array $data, ?UploadedFile $attachment, ?int $adminId): Expense
    {
        $category = Account::query()->findOrFail($data['account_id']);
        $paidFrom = Account::query()->findOrFail($data['paid_from_account_id']);

        // Cost of goods sold is posted by purchases and sales, so it cannot be typed in as an expense.
        if ($category->type !== AccountTypeEnum::EXPENSE) {
            throw ValidationException::withMessages(['account_id' => __('messages.accounting_expense_category_invalid')]);
        }

        // Paid from cash/bank/wallet, or personally by the owner (booked as capital put in).
        if (! $paidFrom->is_cash && $paidFrom->system_key !== 'OWNER_CAPITAL') {
            throw ValidationException::withMessages(['paid_from_account_id' => __('messages.accounting_paid_from_invalid')]);
        }

        $path = $attachment?->store('accounting/expenses', 'local');

        try {
            return DB::transaction(function () use ($data, $path, $adminId, $category, $paidFrom) {
                $memo = trim(($category->name_en).($data['vendor'] ?? false ? ' – '.$data['vendor'] : ''));
                $dimension = $data['campaign'] ?? null;

                $entry = $this->ledger->post([
                    'entry_date' => $data['expense_date'],
                    'memo'       => $memo,
                    'kind'       => 'EXPENSE',
                    'lines'      => [
                        ['account_id' => $category->id, 'debit' => $data['amount'], 'dimension' => $dimension],
                        ['account_id' => $paidFrom->id, 'credit' => $data['amount']],
                    ],
                ], $adminId);

                return Expense::create([
                    'expense_date'         => $data['expense_date'],
                    'account_id'           => $category->id,
                    'paid_from_account_id' => $paidFrom->id,
                    'amount'               => $data['amount'],
                    'vendor'               => $data['vendor'] ?? null,
                    'reference'            => $data['reference'] ?? null,
                    'campaign'             => $dimension,
                    'notes'                => $data['notes'] ?? null,
                    'attachment_path'      => $path,
                    'journal_entry_id'     => $entry->id,
                    'created_by_admin_id'  => $adminId,
                ])->load(['account', 'paidFrom', 'journalEntry']);
            });
        } catch (\Throwable $e) {
            // Do not leave an orphan file behind when the entry was refused (closed month, bad account...).
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }
    }

    /** Reverses the entry and keeps the expense on record, marked void. */
    public function void(Expense $expense, ?string $date, ?int $adminId): Expense
    {
        return DB::transaction(function () use ($expense, $date, $adminId) {
            $expense = Expense::query()->lockForUpdate()->findOrFail($expense->id);

            if ($expense->voided_at) {
                throw ValidationException::withMessages(['expense' => __('messages.accounting_expense_already_void')]);
            }

            $this->ledger->reverse($expense->journalEntry, $date, null, $adminId);
            $expense->update(['voided_at' => now()]);

            return $expense->load(['account', 'paidFrom', 'journalEntry']);
        });
    }
}
