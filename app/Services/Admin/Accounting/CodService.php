<?php

namespace App\Services\Admin\Accounting;

use App\Models\Account;
use App\Models\CodRemittance;
use App\Models\CodRemittanceOrder;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OrderRevenue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cash-on-delivery money. A completed COD order is a receivable from the courier until the courier pays it over;
 * a remittance clears the orders it covers, takes the courier's fees out of what arrives and shows what is still owed.
 */
class CodService
{
    public const OVERDUE_DAYS = 30;

    /** Age buckets in days: [key, label, from, to]. */
    private const BUCKETS = [
        ['0-7', 0, 7],
        ['8-14', 8, 14],
        ['15-30', 15, 30],
        ['31+', 31, null],
    ];

    public function __construct(private readonly LedgerService $ledger)
    {
    }

    /**
     * COD orders booked as revenue and not yet covered by a remittance, oldest first, with how long each has waited.
     *
     * @return array<int, array<string, mixed>>
     */
    public function outstandingRows(?string $asOf = null): array
    {
        $today = CarbonImmutable::parse($asOf ?? now());

        return OrderRevenue::query()
            ->active()
            ->where('payment_method', 'CASH_ON_DELIVERY')
            ->where('entry_date', '<=', $today->toDateString())
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('cod_remittance_orders')
                    ->join('cod_remittances', 'cod_remittances.id', '=', 'cod_remittance_orders.cod_remittance_id')
                    ->whereColumn('cod_remittance_orders.order_id', 'order_revenues.order_id')
                    ->whereNull('cod_remittances.voided_at');
            })
            ->with(['order.user:id,name', 'order.shipment:id,order_id,provider,tracking_number,status'])
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get()
            ->map(function (OrderRevenue $r) use ($today) {
                $days = (int) $r->entry_date->startOfDay()->diffInDays($today->startOfDay());

                return [
                    'order_id'    => $r->order_id,
                    'customer'    => $r->order?->user?->name,
                    'date'        => $r->entry_date->toDateString(),
                    'days'        => max(0, $days),
                    'bucket'      => $this->bucketFor(max(0, $days)),
                    'provider'    => $r->order?->shipment?->provider,
                    'tracking'    => $r->order?->shipment?->tracking_number,
                    'outstanding' => $r->total,
                ];
            })->all();
    }

    /**
     * The ageing summary: totals per bucket and per courier, plus the ledger's own figure to compare with.
     *
     * @return array<string, mixed>
     */
    public function ageing(?string $asOf = null): array
    {
        $rows = $this->outstandingRows($asOf);

        $buckets = collect(self::BUCKETS)->map(fn ($b) => ['key' => $b[0], 'count' => 0, 'outstanding' => 0])->keyBy('key')->all();
        $providers = [];

        foreach ($rows as $row) {
            $buckets[$row['bucket']]['count']++;
            $buckets[$row['bucket']]['outstanding'] += $row['outstanding'];

            $name = $row['provider'] ?: '—';
            $providers[$name] ??= ['provider' => $name, 'count' => 0, 'outstanding' => 0];
            $providers[$name]['count']++;
            $providers[$name]['outstanding'] += $row['outstanding'];
        }

        $total = (int) array_sum(array_column($rows, 'outstanding'));
        $ledger = $this->ledgerBalance($asOf);

        return [
            'as_of'          => $asOf ?? now()->toDateString(),
            'rows'           => $rows,
            'buckets'        => array_values($buckets),
            'providers'      => array_values($providers),
            'outstanding'    => $total,
            'overdue_count'  => count(array_filter($rows, fn ($r) => $r['days'] > self::OVERDUE_DAYS)),
            'overdue_amount' => (int) array_sum(array_map(fn ($r) => $r['days'] > self::OVERDUE_DAYS ? $r['outstanding'] : 0, $rows)),
            'ledger_balance' => $ledger,
            'difference'     => $ledger - $total,
        ];
    }

    /** What the ledger says the courier owes us (the COD receivable account). */
    public function ledgerBalance(?string $asOf = null): int
    {
        $id = Account::forKey('COD_RECEIVABLE')->id;
        $lines = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $id)
            ->when($asOf, fn ($q) => $q->whereDate('journal_entries.entry_date', '<=', $asOf))
            ->selectRaw('COALESCE(SUM(journal_lines.debit),0) as d, COALESCE(SUM(journal_lines.credit),0) as c')
            ->first();

        return (int) $lines->d - (int) $lines->c;
    }

    public function paginate(int $perPage = 20)
    {
        return CodRemittance::query()->with(['depositAccount:id,code,name_ar,name_en', 'journalEntry:id,number'])->withCount('orders')->orderByDesc('remittance_date')->orderByDesc('id')->paginate($perPage);
    }

    /**
     * Records money received from a courier for a set of orders.
     *
     * @param  array{order_ids:array<int,int>, remittance_date:string, deposit_account_id:int, received:int, shipping_fees?:int, provider?:?string, reference?:?string, notes?:?string}  $data  money in piastres
     */
    public function create(array $data, ?int $adminId): CodRemittance
    {
        $deposit = Account::query()->findOrFail($data['deposit_account_id']);

        if (! $deposit->is_cash) {
            throw ValidationException::withMessages(['deposit_account_id' => __('messages.accounting_paid_from_invalid')]);
        }

        return DB::transaction(function () use ($data, $deposit, $adminId) {
            $ids = array_values(array_unique($data['order_ids']));
            $open = collect($this->outstandingRows())->keyBy('order_id');

            if (collect($ids)->contains(fn ($id) => ! $open->has($id))) {
                throw ValidationException::withMessages(['order_ids' => __('messages.accounting_cod_orders_invalid')]);
            }

            $gross = (int) collect($ids)->sum(fn ($id) => $open[$id]['outstanding']);
            $received = (int) $data['received'];
            $shippingFees = (int) ($data['shipping_fees'] ?? 0);
            $otherFees = $gross - $received - $shippingFees;

            if ($received < 0 || $shippingFees < 0 || $otherFees < 0) {
                throw ValidationException::withMessages(['received' => __('messages.accounting_cod_amounts_invalid')]);
            }

            $remittance = CodRemittance::create([
                'provider'            => $data['provider'] ?? null,
                'remittance_date'     => $data['remittance_date'],
                'gross'               => $gross,
                'shipping_fees'       => $shippingFees,
                'other_fees'          => $otherFees,
                'net_received'        => $received,
                'deposit_account_id'  => $deposit->id,
                'reference'           => $data['reference'] ?? null,
                'notes'               => $data['notes'] ?? null,
                'created_by_admin_id' => $adminId,
            ]);

            foreach ($ids as $id) {
                CodRemittanceOrder::create(['cod_remittance_id' => $remittance->id, 'order_id' => $id, 'amount' => $open[$id]['outstanding']]);
            }

            $entry = $this->ledger->post([
                'entry_date'  => $data['remittance_date'],
                'memo'        => __('messages.accounting_cod_memo', ['count' => count($ids)]).($data['reference'] ?? false ? ' #'.$data['reference'] : ''),
                'kind'        => 'COD_REMITTANCE',
                'source_type' => 'cod_remittance',
                'source_id'   => $remittance->id,
                'event'       => 'REMITTANCE',
                'lines'       => [
                    ['account_id' => $deposit->id, 'debit' => $received],
                    ['account_id' => Account::forKey('COURIER_PAYABLE')->id, 'debit' => $shippingFees, 'memo' => __('messages.accounting_cod_shipping_fees')],
                    ['account_id' => Account::forKey('PAYMENT_FEES')->id, 'debit' => $otherFees, 'memo' => __('messages.accounting_cod_other_fees')],
                    ['account_id' => Account::forKey('COD_RECEIVABLE')->id, 'credit' => $gross],
                ],
            ], $adminId);

            $remittance->update(['journal_entry_id' => $entry->id]);

            return $remittance->load(['depositAccount:id,code,name_ar,name_en', 'orders']);
        });
    }

    public function void(CodRemittance $remittance, ?int $adminId): CodRemittance
    {
        return DB::transaction(function () use ($remittance, $adminId) {
            $remittance = CodRemittance::query()->lockForUpdate()->findOrFail($remittance->id);

            if ($remittance->voided_at) {
                throw ValidationException::withMessages(['remittance' => __('messages.accounting_cod_already_voided')]);
            }

            $entry = JournalEntry::query()->findOrFail($remittance->journal_entry_id);
            $this->ledger->reverse($entry, now(), __('messages.accounting_cod_void_memo', ['count' => $remittance->orders()->count()]), $adminId);

            $remittance->update(['voided_at' => now()]);

            return $remittance;
        });
    }

    private function bucketFor(int $days): string
    {
        foreach (self::BUCKETS as [$key, $from, $to]) {
            if ($days >= $from && ($to === null || $days <= $to)) {
                return $key;
            }
        }

        return '31+';
    }
}
