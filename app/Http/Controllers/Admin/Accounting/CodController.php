<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CodRemittance;
use App\Services\Admin\Accounting\CodService;
use App\Services\Admin\Accounting\ReportPresenter;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CodController extends Controller
{
    public function __construct(private readonly CodService $service)
    {
    }

    public function outstanding(): JsonResponse
    {
        return response()->json(['data' => ReportPresenter::pounds($this->service->ageing())]);
    }

    public function index(): JsonResponse
    {
        $page = $this->service->paginate();

        return response()->json([
            'data' => collect($page->items())->map(fn (CodRemittance $r) => $this->present($r))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_ids'          => 'required|array|min:1',
            'order_ids.*'        => 'integer',
            'remittance_date'    => 'required|date|before_or_equal:today',
            'deposit_account_id' => 'required|integer|exists:accounts,id',
            'received'           => 'required|numeric|min:0',
            'shipping_fees'      => 'nullable|numeric|min:0',
            'provider'           => 'nullable|string|max:40',
            'reference'          => 'nullable|string|max:120',
            'notes'              => 'nullable|string|max:1000',
        ]);

        $remittance = $this->service->create([
            'order_ids'          => $data['order_ids'],
            'remittance_date'    => \Carbon\Carbon::parse($data['remittance_date'])->toDateString(),
            'deposit_account_id' => (int) $data['deposit_account_id'],
            'received'           => Money::toPiastres($data['received']),
            'shipping_fees'      => Money::toPiastres($data['shipping_fees'] ?? 0),
            'provider'           => $data['provider'] ?? null,
            'reference'          => $data['reference'] ?? null,
            'notes'              => $data['notes'] ?? null,
        ], $request->user()->id);

        return response()->json(['data' => $this->present($remittance)], 201);
    }

    public function void(Request $request, CodRemittance $remittance): JsonResponse
    {
        $remittance = $this->service->void($remittance, $request->user()->id);

        return response()->json(['data' => $this->present($remittance->loadCount('orders'))]);
    }

    private function present(CodRemittance $r): array
    {
        return [
            'id'              => $r->id,
            'provider'        => $r->provider,
            'remittance_date' => $r->remittance_date->toDateString(),
            'gross'           => Money::toPounds($r->gross),
            'shipping_fees'   => Money::toPounds($r->shipping_fees),
            'other_fees'      => Money::toPounds($r->other_fees),
            'net_received'    => Money::toPounds($r->net_received),
            'reference'       => $r->reference,
            'notes'           => $r->notes,
            'orders_count'    => $r->orders_count ?? $r->orders->count(),
            'deposit_account' => $r->depositAccount?->name_ar,
            'entry_number'    => $r->journalEntry?->number,
            'is_void'         => $r->voided_at !== null,
        ];
    }
}
