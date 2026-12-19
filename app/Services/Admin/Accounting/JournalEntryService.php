<?php

namespace App\Services\Admin\Accounting;

use App\Models\JournalEntry;
use App\Support\Money;

class JournalEntryService
{
    public function __construct(private readonly LedgerService $ledger)
    {
    }

    public function paginate(array $filters, int $perPage = 20)
    {
        return JournalEntry::query()
            ->with(['lines.account', 'createdBy', 'reversal'])
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('memo', 'like', "%{$s}%")
                    ->orWhere('number', ltrim(preg_replace('/\D/', '', $s), '0') ?: 0);
            }))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['account_id'] ?? null, fn ($q, $id) => $q->whereHas('lines', fn ($l) => $l->where('account_id', $id)))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('entry_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('entry_date', '<=', $d))
            ->orderByDesc('entry_date')
            ->orderByDesc('number')
            ->paginate($perPage);
    }

    public function find(int|string $id): JournalEntry
    {
        return JournalEntry::query()->with(['lines.account', 'createdBy', 'reversal', 'reverses'])->findOrFail($id);
    }

    /** A manual entry typed in by the owner; lines come in pounds. */
    public function createManual(array $data, ?int $adminId): JournalEntry
    {
        $lines = array_map(fn (array $line) => [
            'account_id' => $line['account_id'],
            'debit'      => Money::toPiastres($line['debit'] ?? 0),
            'credit'     => Money::toPiastres($line['credit'] ?? 0),
            'memo'       => $line['memo'] ?? null,
            'dimension'  => $line['dimension'] ?? null,
        ], $data['lines']);

        $entry = $this->ledger->post([
            'entry_date' => $data['entry_date'],
            'memo'       => $data['memo'],
            'kind'       => 'MANUAL',
            'lines'      => $lines,
        ], $adminId);

        return $this->find($entry->id);
    }

    public function reverse(int|string $id, ?string $date, ?string $memo, ?int $adminId): JournalEntry
    {
        $reversal = $this->ledger->reverse($this->find($id), $date, $memo, $adminId);

        return $this->find($reversal->id);
    }
}
