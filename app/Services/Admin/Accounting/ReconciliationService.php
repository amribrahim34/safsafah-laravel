<?php

namespace App\Services\Admin\Accounting;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\PeriodReconciliation;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * At month end the owner compares what the books say each cash, bank and wallet account holds with what is really
 * there. Any gap is shown and has to be explained (a note) or fixed (an adjusting entry) before the month is closed.
 */
class ReconciliationService
{
    public function __construct(private readonly PeriodService $periods)
    {
    }

    /** Ledger balance of one account up to and including a date (debit minus credit). */
    public function ledgerBalance(int $accountId, string $asOf): int
    {
        $row = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $accountId)
            ->whereDate('journal_entries.entry_date', '<=', $asOf)
            ->selectRaw('COALESCE(SUM(journal_lines.debit),0) as d, COALESCE(SUM(journal_lines.credit),0) as c')
            ->first();

        return (int) $row->d - (int) $row->c;
    }

    /**
     * Every active cash account with its balance at month end and what was confirmed, if anything.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forMonth(int $year, int $month): array
    {
        $end = CarbonImmutable::create($year, $month, 1)->endOfMonth()->toDateString();
        $saved = PeriodReconciliation::query()->where(['year' => $year, 'month' => $month])->get()->keyBy('account_id');

        return Account::query()->where('is_cash', true)->where('is_active', true)->orderBy('code')->get()->map(function (Account $a) use ($saved, $end) {
            $row = $saved->get($a->id);
            $ledger = $this->ledgerBalance($a->id, $end);

            return [
                'account_id'        => $a->id,
                'code'              => $a->code,
                'name_ar'           => $a->name_ar,
                'name_en'           => $a->name_en,
                'ledger_balance'    => $ledger,
                'statement_balance' => $row?->statement_balance,
                // Recomputed so a later correction in the books is not hidden by an old confirmation.
                'difference'        => $row ? $row->statement_balance - $ledger : null,
                'note'              => $row?->note,
                'confirmed'         => $row !== null,
            ];
        })->all();
    }

    /**
     * @param  array<int, array{account_id:int, statement_balance:int, note?:?string}>  $items  money in piastres
     */
    public function save(int $year, int $month, array $items, ?int $adminId): void
    {
        if ($this->periods->isClosed(CarbonImmutable::create($year, $month, 1))) {
            throw ValidationException::withMessages(['period' => __('messages.accounting_period_already_closed')]);
        }

        $end = CarbonImmutable::create($year, $month, 1)->endOfMonth()->toDateString();
        $cash = Account::query()->where('is_cash', true)->pluck('id')->all();

        foreach ($items as $item) {
            if (! in_array((int) $item['account_id'], $cash, true)) {
                throw ValidationException::withMessages(['items' => __('messages.accounting_paid_from_invalid')]);
            }

            $ledger = $this->ledgerBalance((int) $item['account_id'], $end);

            PeriodReconciliation::updateOrCreate(
                ['year' => $year, 'month' => $month, 'account_id' => (int) $item['account_id']],
                [
                    'statement_balance'      => (int) $item['statement_balance'],
                    'ledger_balance'         => $ledger,
                    'difference'             => (int) $item['statement_balance'] - $ledger,
                    'note'                   => $item['note'] ?? null,
                    'reconciled_by_admin_id' => $adminId,
                ],
            );
        }
    }

    /**
     * Accounts that still need attention for the month: nothing confirmed, or a gap with no explanation.
     *
     * @return array<int, array{account:string, reason:string}>
     */
    public function unresolved(int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, $month, 1)->startOfMonth()->toDateString();
        $out = [];

        foreach ($this->forMonth($year, $month) as $row) {
            // Accounts with nothing in them and nothing moving need no confirmation.
            $moved = JournalLine::query()
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->where('journal_lines.account_id', $row['account_id'])
                ->whereDate('journal_entries.entry_date', '>=', $start)
                ->whereDate('journal_entries.entry_date', '<=', CarbonImmutable::create($year, $month, 1)->endOfMonth()->toDateString())
                ->exists();

            if ($row['ledger_balance'] === 0 && ! $moved && ! $row['confirmed']) {
                continue;
            }

            if (! $row['confirmed']) {
                $out[] = ['account' => $row['name_ar'], 'reason' => 'not_confirmed'];
            } elseif ($row['difference'] !== 0 && ! trim((string) $row['note'])) {
                $out[] = ['account' => $row['name_ar'], 'reason' => 'unexplained_difference'];
            }
        }

        return $out;
    }
}
