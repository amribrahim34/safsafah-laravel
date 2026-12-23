<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\StoreInventoryAdjustmentRequest;
use App\Http\Requests\Admin\Accounting\StoreOpeningStockRequest;
use App\Models\InventoryMovement;
use App\Services\Admin\Accounting\InventoryService;
use App\Services\Admin\Accounting\ReportPresenter;
use App\Support\Money;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function __construct(private readonly InventoryService $service)
    {
    }

    public function index(Request $request)
    {
        return response()->json(['data' => ReportPresenter::pounds($this->service->summary($request->query('search')))]);
    }

    public function movements(Request $request, int $productId)
    {
        $page = $this->service->movements($productId);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($m) => [
                'id'          => $m->id,
                'type'        => $m->type,
                'quantity'    => $m->quantity,
                'total_value' => Money::toPounds($m->total_value),
                'memo'        => $m->memo,
                'expiry_date' => $m->expiry_date?->toDateString(),
                'created_at'  => $m->created_at?->toIso8601String(),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function updateExpiry(Request $request, InventoryMovement $movement)
    {
        $data = $request->validate(['expiry_date' => 'present|nullable|date_format:Y-m-d']);
        $this->service->setExpiry($movement, $data['expiry_date']);

        return response()->json(['data' => ReportPresenter::pounds($this->service->summary())]);
    }

    public function openingStock(StoreOpeningStockRequest $request)
    {
        $this->service->openingStock($request->integer('product_id'), $request->integer('quantity'), Money::toPiastres($request->input('unit_cost')), $request->user()->id, $request->input('expiry_date'));

        return response()->json(['data' => ReportPresenter::pounds($this->service->summary())], 201);
    }

    public function adjust(StoreInventoryAdjustmentRequest $request)
    {
        $this->service->adjust(
            $request->integer('product_id'),
            $request->integer('quantity'),
            $request->filled('unit_cost') ? Money::toPiastres($request->input('unit_cost')) : null,
            $request->input('date'),
            $request->input('memo'),
            $request->user()->id,
            $request->input('expiry_date'),
        );

        return response()->json(['data' => ReportPresenter::pounds($this->service->summary())], 201);
    }
}
