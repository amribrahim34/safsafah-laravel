<?php

namespace App\Services\Admin\Accounting;

use App\Enums\PeriodStatusEnum;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A month without a row is open. Closing locks it: nothing can be posted with a date inside it.
 */
class PeriodService
{
    public function isClosed(CarbonInterface|string $date): bool
    {
        $date = CarbonImmutable::parse($date);

        return FiscalPeriod::query()
            ->where('year', $date->year)
            ->where('month', $date->month)
            ->where('status', PeriodStatusEnum::CLOSED->value)
            ->exists();
    }

    /** @throws ValidationException when the month the date falls in is closed */
    public function assertOpen(CarbonInterface|string $date): void
    {
        if ($this->isClosed($date)) {
            $date = CarbonImmutable::parse($date);

            throw ValidationException::withMessages([
                'entry_date' => __('messages.accounting_period_closed', ['month' => $date->format('Y-m')]),
            ]);
        }
    }

    /**
     * The twelve months ending at the current one, with their status, newest first.
     *
     * @return array<int, array{year:int, month:int, status:string, closed_at:?string}>
     */
    public function recent(int $months = 12): array
    {
        $rows = FiscalPeriod::query()->get()->keyBy(fn (FiscalPeriod $p) => sprintf('%04d-%02d', $p->year, $p->month));
        $cursor = CarbonImmutable::today()->startOfMonth();
        $out = [];

        for ($i = 0; $i < $months; $i++) {
            $key = $cursor->format('Y-m');
            $row = $rows->get($key);

            $out[] = [
                'year'      => $cursor->year,
                'month'     => $cursor->month,
                'status'    => $row?->status->value ?? PeriodStatusEnum::OPEN->value,
                'closed_at' => $row?->closed_at?->toIso8601String(),
            ];

            $cursor = $cursor->subMonth();
        }

        return $out;
    }

    /**
     * What must be true before a month can be closed. "blocking" checks stop the close; "warning" checks can be
     * acknowledged by the owner; "info" lines are shown for awareness only.
     *
     * @return array{ready:bool, warnings:int, checks:array<int, array<string, mixed>>}
     */
    public function checklist(int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, $month, 1)->startOfDay();
        $end = $start->endOfMonth();

        $monthEnded = $end->lt(CarbonImmutable::today());

        // Debits must equal credits across every line posted up to the end of the month.
        $totals = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereDate('journal_entries.entry_date', '<=', $end->toDateString())
            ->selectRaw('COALESCE(SUM(journal_lines.debit),0) as d, COALESCE(SUM(journal_lines.credit),0) as c')
            ->first();

        $balanced = (int) $totals->d === (int) $totals->c;

        $checks = array_merge([
            ['key' => 'month_ended', 'severity' => 'blocking', 'ok' => $monthEnded, 'detail' => $monthEnded ? null : __('messages.accounting_month_not_ended')],
            ['key' => 'ledger_balanced', 'severity' => 'blocking', 'ok' => $balanced, 'detail' => $balanced ? null : (string) ((int) $totals->d - (int) $totals->c)],
        ], app(ClosingChecks::class)->forMonth($year, $month));

        return [
            'ready'    => collect($checks)->where('severity', 'blocking')->every(fn (array $c) => $c['ok']),
            'warnings' => collect($checks)->where('severity', 'warning')->where('ok', false)->count(),
            'checks'   => $checks,
        ];
    }

    public function close(int $year, int $month, ?int $adminId, bool $acknowledgeWarnings = false): FiscalPeriod
    {
        $checklist = $this->checklist($year, $month);

        if (! $checklist['ready']) {
            throw ValidationException::withMessages(['period' => __('messages.accounting_period_not_ready')]);
        }

        if ($checklist['warnings'] > 0 && ! $acknowledgeWarnings) {
            throw ValidationException::withMessages(['period' => __('messages.accounting_period_has_warnings')]);
        }

        $accepted = collect($checklist['checks'])->where('severity', 'warning')->where('ok', false)->pluck('key')->values()->all();

        return DB::transaction(function () use ($year, $month, $adminId, $accepted) {
            $period = FiscalPeriod::query()->where(['year' => $year, 'month' => $month])->lockForUpdate()->first()
                ?? new FiscalPeriod(['year' => $year, 'month' => $month]);

            if ($period->exists && $period->status === PeriodStatusEnum::CLOSED) {
                throw ValidationException::withMessages(['period' => __('messages.accounting_period_already_closed')]);
            }

            $end = CarbonImmutable::create($year, $month, 1)->endOfMonth()->toDateString();
            $reports = app(ReportService::class);
            $trial = $reports->trialBalance($end);
            $pl = $reports->profitAndLoss(sprintf('%04d-%02d-01', $year, $month), $end);

            $history = $period->history ?? [];
            $history[] = ['action' => 'close', 'at' => now()->toIso8601String(), 'admin_id' => $adminId, 'note' => null, 'accepted_warnings' => $accepted];

            $period->fill([
                'status'             => PeriodStatusEnum::CLOSED->value,
                'closed_at'          => now(),
                'closed_by_admin_id' => $adminId,
                'history'            => $history,
                'snapshot'           => [
                    'total_debit'   => $trial['total_debit'],
                    'total_credit'  => $trial['total_credit'],
                    'net_profit'    => $pl['net_profit'],
                    'entries_count' => JournalEntry::query()->whereDate('entry_date', '<=', $end)->count(),
                    'balances'      => app(ClosingChecks::class)->balances($end),
                ],
            ])->save();

            return $period;
        });
    }

    public function reopen(int $year, int $month, ?int $adminId, string $note): FiscalPeriod
    {
        return DB::transaction(function () use ($year, $month, $adminId, $note) {
            $period = FiscalPeriod::query()->where(['year' => $year, 'month' => $month])->lockForUpdate()->first();

            if (! $period || $period->status !== PeriodStatusEnum::CLOSED) {
                throw ValidationException::withMessages(['period' => __('messages.accounting_period_not_closed')]);
            }

            $history = $period->history ?? [];
            $history[] = ['action' => 'reopen', 'at' => now()->toIso8601String(), 'admin_id' => $adminId, 'note' => $note];

            $period->fill([
                'status'             => PeriodStatusEnum::OPEN->value,
                'closed_at'          => null,
                'closed_by_admin_id' => null,
                'history'            => $history,
            ])->save();

            return $period;
        });
    }
}
