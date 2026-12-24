<?php

namespace App\Http\Controllers;

use App\Http\Requests\StockAlertRequest;
use App\Models\Product;
use App\Services\StockAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/** "Notify me when available", shared by the website and the app. */
class StockAlertController extends Controller
{
    public function store(StockAlertRequest $request, int $product, StockAlertService $alerts): JsonResponse
    {
        $product = Product::findOrFail($product);

        if ($product->is_available) {
            throw ValidationException::withMessages(['product' => __('messages.stock_alert_available')]);
        }

        $alerts->subscribe($product, $request->customer(), $request->validated(), app()->getLocale());

        return response()->json(['data' => ['subscribed' => true]], 201);
    }
}
