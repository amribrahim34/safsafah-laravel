<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Shipping\QuoteShipmentRequest;
use App\Models\Order;
use App\Services\Admin\ShippingService;
use Illuminate\Http\JsonResponse;

class OrderShippingQuoteController extends Controller
{
    public function __construct(private readonly ShippingService $shipping) {}

    public function store(QuoteShipmentRequest $request, Order $order): JsonResponse
    {
        return response()->json(['data' => $this->shipping->quotes($order, $request->validated())]);
    }
}
