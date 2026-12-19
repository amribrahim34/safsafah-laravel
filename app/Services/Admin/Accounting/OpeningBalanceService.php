<?php

namespace App\Services\Admin\Accounting;

use App\Models\Account;
use App\Models\JournalEntry;
use Illuminate\Validation\ValidationException;

/**
 * The balances the business starts with on the day the books begin (cash in the drawer, bank balance,
 * stock on the shelf, money owed to suppliers...). Posted once as a single entry; the difference goes
 * to the "Opening balance equity" account, which is what makes the entry balance.
 */
class OpeningBalanceService
{
    public function __construct(private readonly LedgerService $ledger)
    {
    }

    public function current(): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('kind', 'OPENING')
            ->whereDoesntHave('reversal')
            ->with('lines.account')
            ->first();
    }

    /**
     * @param  array<int, array{account_id:int, balance:int}>  $balances  balance in piastres on the account's normal side
     */
    public function post(string $date, array $balances, ?int $adminId): JournalEntry
    {
        if ($this->current()) {
            throw ValidationException::withMessages(['opening' => __('messages.accounting_opening_exists')]);
        }

        $equity = Account::forKey('OPENING_BALANCE_EQUITY');
        $accounts = Account::query()->whereIn('id', array_column($balances, 'account_id'))->get()->keyBy('id');

        $lines = [];
        $net = 0; // debits minus credits of the lines we add

        foreach ($balances as $row) {
            $account = $accounts[$row['account_id']] ?? null;

            if (! $account || $account->type->isProfitAndLoss() || $account->id === $equity->id) {
                throw ValidationException::withMessages(['balances' => __('messages.accounting_opening_account_invalid')]);
            }

            if ($row['balance'] === 0) {
                continue;
            }

            $debitSide = $account->type->isDebitNormal() === ($row['balance'] > 0);
            $amount = abs($row['balance']);

            $lines[] = ['account_id' => $account->id, 'debit' => $debitSide ? $amount : 0, 'credit' => $debitSide ? 0 : $amount];
            $net += $debitSide ? $amount : -$amount;
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['balances' => __('messages.accounting_opening_empty')]);
        }

        // Whatever the assets exceed the liabilities by is the owner's starting equity.
        $lines[] = ['account_id' => $equity->id, 'debit' => $net < 0 ? -$net : 0, 'credit' => $net > 0 ? $net : 0];

        return $this->ledger->post([
            'entry_date' => $date,
            'memo'       => __('messages.accounting_opening_memo'),
            'kind'       => 'OPENING',
            'lines'      => $lines,
        ], $adminId);
    }
}
