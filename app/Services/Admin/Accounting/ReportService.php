<?php

namespace App\Services\Admin\Accounting;

use App\Enums\AccountTypeEnum;
use App\Models\Account;
use App\Models\JournalLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every figure here is read straight from journal_lines, so the reports can never disagree with
 * the ledger. Amounts are integer piastres; resources and exports convert for display.
 */
class ReportService
{
    /**
     * Debit and credit balance of every account that has activity up to $asOf.
     *
     * @return array{as_of:string, rows:array<int, array<string, mixed>>, total_debit:int, total_credit:int, balanced:bool}
     */
    public function trialBalance(string $asOf): array
    {
        $sums = $this->sumsByAccount(null, $asOf);
        $accounts = Account::query()->whereIn('id', $sums->keys())->orderBy('code')->get();

        $rows = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($accounts as $account) {
            $net = (int) $sums[$account->id]->debit - (int) $sums[$account->id]->credit;
            $debit = max($net, 0);
            $credit = max(-$net, 0);
            $totalDebit += $debit;
            $totalCredit += $credit;

            $rows[] = $this->accountInfo($account) + ['debit' => $debit, 'credit' => $credit];
        }

        return [
            'as_of'        => $asOf,
            'rows'         => $rows,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
            'balanced'     => $totalDebit === $totalCredit,
        ];
    }

    /**
     * Revenue less cost of goods sold and expenses over a date range, one column per month.
     * With $compare the same figures are added for the equally long period just before.
     *
     * @return array<string, mixed>
     */
    public function profitAndLoss(string $from, string $to, bool $compare = false): array
    {
        $current = $this->profitAndLossFigures($from, $to);

        $previous = null;
        if ($compare) {
            $start = CarbonImmutable::parse($from);
            $end = CarbonImmutable::parse($to);
            $days = $start->diffInDays($end) + 1;
            $prevTo = $start->subDay();
            $prevFrom = $prevTo->subDays($days - 1);
            $previous = $this->profitAndLossFigures($prevFrom->toDateString(), $prevTo->toDateString());
        }

        $accounts = Account::query()
            ->whereIn('type', [AccountTypeEnum::REVENUE->value, AccountTypeEnum::COGS->value, AccountTypeEnum::EXPENSE->value])
            ->orderBy('code')
            ->get()
            ->filter(fn (Account $a) => isset($current['by_account'][$a->id]) || isset($previous['by_account'][$a->id]));

        $sections = ['revenue' => [], 'cogs' => [], 'expenses' => []];

        foreach ($accounts as $account) {
            $months = $current['by_account'][$account->id] ?? [];
            $row = $this->accountInfo($account) + [
                'months' => $months,
                'total'  => array_sum($months),
            ];

            if ($previous !== null) {
                $row['previous_total'] = array_sum($previous['by_account'][$account->id] ?? []);
            }

            $sections[match ($account->type) {
                AccountTypeEnum::REVENUE => 'revenue',
                AccountTypeEnum::COGS    => 'cogs',
                default                  => 'expenses',
            }][] = $row;
        }

        $sectionTotal = fn (array $rows, string $key) => array_sum(array_column($rows, $key));
        $monthTotals = function (array $rows): array {
            $out = [];
            foreach ($rows as $row) {
                foreach ($row['months'] as $month => $amount) {
                    $out[$month] = ($out[$month] ?? 0) + $amount;
                }
            }

            return $out;
        };

        $revenue = $sectionTotal($sections['revenue'], 'total');
        $cogs = $sectionTotal($sections['cogs'], 'total');
        $expenses = $sectionTotal($sections['expenses'], 'total');

        $result = [
            'from'          => $from,
            'to'            => $to,
            'months'        => $this->monthKeys($from, $to),
            'revenue'       => $sections['revenue'],
            'cogs'          => $sections['cogs'],
            'expenses'      => $sections['expenses'],
            'total_revenue' => $revenue,
            'total_cogs'    => $cogs,
            'gross_profit'  => $revenue - $cogs,
            'total_expenses' => $expenses,
            'net_profit'    => $revenue - $cogs - $expenses,
            'month_totals'  => [
                'revenue'  => $monthTotals($sections['revenue']),
                'cogs'     => $monthTotals($sections['cogs']),
                'expenses' => $monthTotals($sections['expenses']),
            ],
        ];

        if ($previous !== null) {
            $prevRevenue = $sectionTotal($sections['revenue'], 'previous_total');
            $prevCogs = $sectionTotal($sections['cogs'], 'previous_total');
            $prevExpenses = $sectionTotal($sections['expenses'], 'previous_total');

            $result['previous'] = [
                'from'           => $prevFrom->toDateString(),
                'to'             => $prevTo->toDateString(),
                'total_revenue'  => $prevRevenue,
                'total_cogs'     => $prevCogs,
                'gross_profit'   => $prevRevenue - $prevCogs,
                'total_expenses' => $prevExpenses,
                'net_profit'     => $prevRevenue - $prevCogs - $prevExpenses,
            ];
        }

        return $result;
    }

    /**
     * Assets against liabilities and equity at a date. Profit not yet moved to retained earnings
     * (there is no year-end entry yet) is shown as its own equity line so the sheet still balances.
     *
     * @return array<string, mixed>
     */
    public function balanceSheet(string $asOf): array
    {
        $sums = $this->sumsByAccount(null, $asOf);
        $accounts = Account::query()->whereIn('id', $sums->keys())->orderBy('code')->get();

        $groups = ['assets' => [], 'liabilities' => [], 'equity' => []];
        $earnings = 0;

        foreach ($accounts as $account) {
            $net = (int) $sums[$account->id]->debit - (int) $sums[$account->id]->credit;

            if ($account->type->isProfitAndLoss()) {
                // Debit-normal costs reduce profit, revenue raises it.
                $earnings += -$net;
                continue;
            }

            $balance = $account->type->isDebitNormal() ? $net : -$net;
            $groups[match ($account->type) {
                AccountTypeEnum::ASSET     => 'assets',
                AccountTypeEnum::LIABILITY => 'liabilities',
                default                    => 'equity',
            }][] = $this->accountInfo($account) + ['balance' => $balance];
        }

        $totalAssets = array_sum(array_column($groups['assets'], 'balance'));
        $totalLiabilities = array_sum(array_column($groups['liabilities'], 'balance'));
        $totalEquity = array_sum(array_column($groups['equity'], 'balance')) + $earnings;

        return [
            'as_of'             => $asOf,
            'assets'            => $groups['assets'],
            'liabilities'       => $groups['liabilities'],
            'equity'            => $groups['equity'],
            'current_earnings'  => $earnings,
            'total_assets'      => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_equity'      => $totalEquity,
            'balanced'          => $totalAssets === $totalLiabilities + $totalEquity,
        ];
    }

    /**
     * One account's statement: opening balance, every movement with a running balance, closing balance.
     *
     * @return array<string, mixed>
     */
    public function generalLedger(int $accountId, string $from, string $to): array
    {
        $account = Account::query()->findOrFail($accountId);
        $sign = $account->type->isDebitNormal() ? 1 : -1;

        $opening = $this->sumsByAccount(null, CarbonImmutable::parse($from)->subDay()->toDateString(), $accountId)->get($accountId);
        $balance = $opening ? ((int) $opening->debit - (int) $opening->credit) * $sign : 0;
        $openingBalance = $balance;

        $lines = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $accountId)
            ->whereDate('journal_entries.entry_date', '>=', $from)
            ->whereDate('journal_entries.entry_date', '<=', $to)
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_entries.number')
            ->orderBy('journal_lines.id')
            ->get([
                'journal_lines.id', 'journal_lines.debit', 'journal_lines.credit', 'journal_lines.memo as line_memo',
                'journal_lines.dimension', 'journal_entries.id as entry_id', 'journal_entries.number',
                'journal_entries.entry_date', 'journal_entries.memo as entry_memo',
            ]);

        $rows = [];
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($lines as $line) {
            $balance += ($line->debit - $line->credit) * $sign;
            $totalDebit += $line->debit;
            $totalCredit += $line->credit;

            $rows[] = [
                'entry_id'  => $line->entry_id,
                'reference' => 'JE-'.str_pad((string) $line->number, 6, '0', STR_PAD_LEFT),
                'date'      => CarbonImmutable::parse($line->entry_date)->toDateString(),
                'memo'      => $line->line_memo ?: $line->entry_memo,
                'dimension' => $line->dimension,
                'debit'     => (int) $line->debit,
                'credit'    => (int) $line->credit,
                'balance'   => $balance,
            ];
        }

        return [
            'account'         => $this->accountInfo($account),
            'from'            => $from,
            'to'              => $to,
            'opening_balance' => $openingBalance,
            'rows'            => $rows,
            'total_debit'     => $totalDebit,
            'total_credit'    => $totalCredit,
            'closing_balance' => $balance,
        ];
    }

    /**
     * Marketing spend (the Marketing account and everything under it) by platform, campaign and month.
     * Reversed (voided) spend nets out.
     *
     * @return array<string, mixed>
     */
    public function marketing(string $from, string $to): array
    {
        $root = Account::query()->where('system_key', 'MARKETING')->first();
        $ids = $root ? Account::query()->where('id', $root->id)->orWhere('parent_id', $root->id)->pluck('id') : collect();

        $lines = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_lines.account_id', $ids)
            ->whereDate('journal_entries.entry_date', '>=', $from)
            ->whereDate('journal_entries.entry_date', '<=', $to)
            ->get(['journal_lines.account_id', 'journal_lines.debit', 'journal_lines.credit', 'journal_lines.dimension', 'journal_entries.entry_date']);

        $accounts = Account::query()->whereIn('id', $ids)->get()->keyBy('id');

        $byAccount = [];
        $byCampaign = [];
        $byMonth = [];

        foreach ($lines as $line) {
            $amount = (int) $line->debit - (int) $line->credit;
            $month = CarbonImmutable::parse($line->entry_date)->format('Y-m');
            $campaign = $line->dimension ?: '';

            $byAccount[$line->account_id] = ($byAccount[$line->account_id] ?? 0) + $amount;
            $byCampaign[$campaign] = ($byCampaign[$campaign] ?? 0) + $amount;
            $byMonth[$month] = ($byMonth[$month] ?? 0) + $amount;
        }

        ksort($byMonth);

        return [
            'from'        => $from,
            'to'          => $to,
            'total'       => array_sum($byAccount),
            'by_account'  => collect($byAccount)->map(fn ($amount, $id) => $this->accountInfo($accounts[$id]) + ['total' => $amount])->sortBy('code')->values()->all(),
            'by_campaign' => collect($byCampaign)->map(fn ($amount, $name) => ['campaign' => $name, 'total' => $amount])->sortByDesc('total')->values()->all(),
            'by_month'    => collect($byMonth)->map(fn ($amount, $month) => ['month' => $month, 'total' => $amount])->values()->all(),
        ];
    }

    /**
     * Natural-side amount per account and per month for the profit & loss accounts.
     *
     * @return array{by_account: array<int, array<string, int>>}
     */
    private function profitAndLossFigures(string $from, string $to): array
    {
        $rows = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereIn('accounts.type', [AccountTypeEnum::REVENUE->value, AccountTypeEnum::COGS->value, AccountTypeEnum::EXPENSE->value])
            ->whereDate('journal_entries.entry_date', '>=', $from)
            ->whereDate('journal_entries.entry_date', '<=', $to)
            ->groupBy('journal_lines.account_id', 'accounts.type', 'journal_entries.entry_date')
            ->get([
                'journal_lines.account_id', 'accounts.type', 'journal_entries.entry_date',
                DB::raw('SUM(journal_lines.debit) as debit'), DB::raw('SUM(journal_lines.credit) as credit'),
            ]);

        $byAccount = [];

        foreach ($rows as $row) {
            $month = CarbonImmutable::parse($row->entry_date)->format('Y-m');
            $amount = $row->type === AccountTypeEnum::REVENUE->value
                ? (int) $row->credit - (int) $row->debit
                : (int) $row->debit - (int) $row->credit;

            $byAccount[$row->account_id][$month] = ($byAccount[$row->account_id][$month] ?? 0) + $amount;
        }

        foreach ($byAccount as &$months) {
            ksort($months);
        }

        return ['by_account' => $byAccount];
    }

    /**
     * @return Collection<int, object{debit:int|string, credit:int|string}>  keyed by account id
     */
    private function sumsByAccount(?string $from, string $to, ?int $accountId = null): Collection
    {
        return JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->when($accountId, fn ($q) => $q->where('journal_lines.account_id', $accountId))
            ->when($from, fn ($q) => $q->whereDate('journal_entries.entry_date', '>=', $from))
            ->whereDate('journal_entries.entry_date', '<=', $to)
            ->groupBy('journal_lines.account_id')
            ->get(['journal_lines.account_id', DB::raw('SUM(journal_lines.debit) as debit'), DB::raw('SUM(journal_lines.credit) as credit')])
            ->keyBy('account_id');
    }

    /** @return array<int, string> every YYYY-MM from the start month to the end month */
    private function monthKeys(string $from, string $to): array
    {
        $cursor = CarbonImmutable::parse($from)->startOfMonth();
        $end = CarbonImmutable::parse($to)->startOfMonth();
        $keys = [];

        while ($cursor->lte($end)) {
            $keys[] = $cursor->format('Y-m');
            $cursor = $cursor->addMonth();
        }

        return $keys;
    }

    /** @return array{id:int, code:string, name_en:string, name_ar:string, type:string} */
    private function accountInfo(Account $account): array
    {
        return [
            'id'      => $account->id,
            'code'    => $account->code,
            'name_en' => $account->name_en,
            'name_ar' => $account->name_ar,
            'type'    => $account->type->value,
        ];
    }
}
