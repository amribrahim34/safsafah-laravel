<?php

namespace App\Services\Admin\Accounting;

use App\Models\Account;
use App\Models\JournalEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only way anything gets into the ledger. It guarantees that every entry balances, that no
 * line goes to a missing or inactive account, that closed months stay closed, and that an
 * automatic event is posted at most once.
 */
class LedgerService
{
    public function __construct(private readonly PeriodService $periods)
    {
    }

    /**
     * @param  array{
     *     entry_date: CarbonInterface|string,
     *     memo?: ?string,
     *     kind?: string,
     *     source_type?: ?string,
     *     source_id?: ?int,
     *     event?: ?string,
     *     reverses_entry_id?: ?int,
     *     lines: array<int, array{account_id:int, debit?:int, credit?:int, memo?:?string, dimension?:?string}>
     * }  $data  amounts are integer piastres
     */
    public function post(array $data, ?int $adminId = null): JournalEntry
    {
        return DB::transaction(function () use ($data, $adminId) {
            $sourceType = $data['source_type'] ?? null;
            $sourceId = $data['source_id'] ?? null;
            $event = $data['event'] ?? null;

            // The same event twice (a retry, a backfill re-run) returns what is already there.
            if ($sourceType && $sourceId && $event) {
                $existing = JournalEntry::query()
                    ->where(['source_type' => $sourceType, 'source_id' => $sourceId, 'event' => $event])
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            $lines = $this->normalizeLines($data['lines'] ?? []);
            $this->assertBalanced($lines);
            $this->assertAccountsUsable($lines);
            $this->periods->assertOpen($data['entry_date']);

            $entry = JournalEntry::create([
                'number'              => $this->nextNumber(),
                'entry_date'          => $data['entry_date'],
                'memo'                => $data['memo'] ?? null,
                'kind'                => $data['kind'] ?? 'MANUAL',
                'source_type'         => $sourceType,
                'source_id'           => $sourceId,
                'event'               => $event,
                'reverses_entry_id'   => $data['reverses_entry_id'] ?? null,
                'created_by_admin_id' => $adminId,
            ]);

            $entry->lines()->createMany($lines);

            return $entry->load('lines.account');
        });
    }

    /**
     * Cancels an entry by posting the opposite one. The original stays untouched and linked.
     */
    public function reverse(JournalEntry $entry, CarbonInterface|string|null $date = null, ?string $memo = null, ?int $adminId = null): JournalEntry
    {
        return DB::transaction(function () use ($entry, $date, $memo, $adminId) {
            // Lock the original so two clicks cannot create two reversals.
            $entry = JournalEntry::query()->lockForUpdate()->findOrFail($entry->id);

            if ($entry->reverses_entry_id) {
                throw ValidationException::withMessages(['entry' => __('messages.accounting_cannot_reverse_a_reversal')]);
            }

            if ($entry->reversal()->exists()) {
                throw ValidationException::withMessages(['entry' => __('messages.accounting_already_reversed')]);
            }

            $lines = $entry->lines->map(fn ($line) => [
                'account_id' => $line->account_id,
                'debit'      => $line->credit,
                'credit'     => $line->debit,
                'memo'       => $line->memo,
                'dimension'  => $line->dimension,
            ])->all();

            return $this->post([
                'entry_date'        => $date ?? now()->toDateString(),
                'memo'              => $memo ?: __('messages.accounting_reversal_of', ['ref' => $entry->reference]),
                'kind'              => 'REVERSAL',
                'reverses_entry_id' => $entry->id,
                'lines'             => $lines,
            ], $adminId);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array{account_id:int, debit:int, credit:int, memo:?string, dimension:?string}>
     */
    private function normalizeLines(array $lines): array
    {
        $out = [];

        foreach ($lines as $line) {
            $debit = (int) ($line['debit'] ?? 0);
            $credit = (int) ($line['credit'] ?? 0);

            if ($debit < 0 || $credit < 0) {
                throw ValidationException::withMessages(['lines' => __('messages.accounting_line_negative')]);
            }

            // A line is one side only, and a zero line carries nothing.
            if (($debit > 0) === ($credit > 0)) {
                if ($debit === 0 && $credit === 0) {
                    continue;
                }
                throw ValidationException::withMessages(['lines' => __('messages.accounting_line_one_side')]);
            }

            $out[] = [
                'account_id' => (int) $line['account_id'],
                'debit'      => $debit,
                'credit'     => $credit,
                'memo'       => $line['memo'] ?? null,
                'dimension'  => $line['dimension'] ?? null,
            ];
        }

        if (count($out) < 2) {
            throw ValidationException::withMessages(['lines' => __('messages.accounting_entry_needs_two_lines')]);
        }

        return $out;
    }

    private function assertBalanced(array $lines): void
    {
        $debit = array_sum(array_column($lines, 'debit'));
        $credit = array_sum(array_column($lines, 'credit'));

        if ($debit !== $credit) {
            throw ValidationException::withMessages(['lines' => __('messages.accounting_entry_unbalanced')]);
        }
    }

    private function assertAccountsUsable(array $lines): void
    {
        $ids = array_unique(array_column($lines, 'account_id'));
        $usable = Account::query()->whereIn('id', $ids)->where('is_active', true)->count();

        if ($usable !== count($ids)) {
            throw ValidationException::withMessages(['lines' => __('messages.accounting_account_unusable')]);
        }
    }

    private function nextNumber(): int
    {
        return ((int) DB::table('journal_entries')->lockForUpdate()->max('number')) + 1;
    }
}
