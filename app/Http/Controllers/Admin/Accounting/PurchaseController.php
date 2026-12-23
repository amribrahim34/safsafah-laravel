<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\ReverseJournalEntryRequest;
use App\Http\Requests\Admin\Accounting\StorePurchaseRequest;
use App\Http\Requests\Admin\Accounting\StoreSupplierPaymentRequest;
use App\Http\Resources\Admin\Accounting\PurchaseResource;
use App\Models\Purchase;
use App\Models\PurchaseLine;
use App\Services\Admin\Accounting\InventoryService;
use App\Models\SupplierPayment;
use App\Services\Admin\Accounting\PurchaseService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PurchaseController extends Controller
{
    public function __construct(private readonly PurchaseService $service)
    {
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search'      => 'nullable|string|max:100',
            'supplier_id' => 'nullable|integer',
            'from'        => 'nullable|date',
            'to'          => 'nullable|date',
            'status'      => 'nullable|in:active,voided,unpaid',
            'per_page'    => 'nullable|integer|min:1|max:100',
        ]);

        return PurchaseResource::collection($this->service->paginate($filters, $filters['per_page'] ?? 20));
    }

    public function show(string $id)
    {
        return new PurchaseResource($this->service->find($id));
    }

    public function store(StorePurchaseRequest $request)
    {
        $data = $request->validated();
        $data['lines'] = array_map(fn (array $line) => ['unit_cost' => Money::toPiastres($line['unit_cost'])] + $line, $data['lines']);

        $purchase = $this->service->create($data, $request->file('attachment'), $request->user()->id);

        return (new PurchaseResource($purchase))->response()->setStatusCode(201);
    }

    public function updateLineExpiry(Request $request, PurchaseLine $line, InventoryService $inventory)
    {
        $data = $request->validate(['expiry_date' => 'present|nullable|date_format:Y-m-d']);
        $inventory->setLineExpiry($line, $data['expiry_date']);

        return new PurchaseResource($this->service->find($line->purchase_id));
    }

    public function void(ReverseJournalEntryRequest $request, Purchase $purchase)
    {
        return new PurchaseResource($this->service->void($purchase, $request->input('date'), $request->user()->id));
    }

    public function storePayment(StoreSupplierPaymentRequest $request, Purchase $purchase)
    {
        $data = $request->validated();
        $data['amount'] = Money::toPiastres($data['amount']);

        $this->service->addPayment($purchase, $data, $request->user()->id);

        return (new PurchaseResource($this->service->find($purchase->id)))->response()->setStatusCode(201);
    }

    public function voidPayment(ReverseJournalEntryRequest $request, SupplierPayment $payment)
    {
        $this->service->voidPayment($payment, $request->input('date'), $request->user()->id);

        return new PurchaseResource($this->service->find($payment->purchase_id));
    }

    public function attachment(Purchase $purchase)
    {
        abort_unless($purchase->attachment_path && Storage::disk('local')->exists($purchase->attachment_path), 404);

        return Storage::disk('local')->download($purchase->attachment_path);
    }
}
