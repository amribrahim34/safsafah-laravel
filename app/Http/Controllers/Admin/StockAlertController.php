<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockAlert;
use Illuminate\Http\JsonResponse;

/** Who is waiting for which product. */
class StockAlertController extends Controller
{
    public function index(): JsonResponse
    {
        $waiting = 'SUM(CASE WHEN notified_at IS NULL AND contacted_at IS NULL THEN 1 ELSE 0 END)';

        $page = StockAlert::query()
            ->selectRaw("product_id, {$waiting} as waiting_count, COUNT(*) as total_count, MAX(created_at) as last_requested_at")
            ->groupBy('product_id')
            ->orderByRaw("{$waiting} DESC")
            ->orderByDesc('last_requested_at')
            ->with('product')
            ->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (StockAlert $row) => [
                'product' => [
                    'id' => $row->product->id,
                    'name_ar' => $row->product->name_ar,
                    'name_en' => $row->product->name_en,
                    'image' => $row->product->image_url,
                    'is_available' => (bool) $row->product->is_available,
                ],
                'waiting_count' => (int) $row->waiting_count,
                'total_count' => (int) $row->total_count,
                'last_requested_at' => $row->last_requested_at,
            ]),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Product $product): JsonResponse
    {
        $alerts = StockAlert::where('product_id', $product->id)->with('user')->latest('id')->get();

        return response()->json(['data' => $alerts->map(fn (StockAlert $alert) => $this->row($alert))]);
    }

    public function contacted(StockAlert $alert): JsonResponse
    {
        $alert->update(['contacted_at' => $alert->contacted_at ?? now()]);

        return response()->json(['data' => $this->row($alert)]);
    }

    private function row(StockAlert $alert): array
    {
        return [
            'id' => $alert->id,
            'customer_name' => $alert->user?->name,
            'email' => $alert->email,
            'mobile' => $alert->mobile ?: $alert->user?->mobile,
            'status' => $alert->status(),
            'created_at' => $alert->created_at,
            'notified_at' => $alert->notified_at,
            'contacted_at' => $alert->contacted_at,
        ];
    }
}
