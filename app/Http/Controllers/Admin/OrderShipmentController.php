<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ShippingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Shipping\BookShipmentRequest;
use App\Http\Resources\Admin\ShipmentResource;
use App\Models\Order;
use App\Services\Admin\ShippingService;
use Illuminate\Http\JsonResponse;

class OrderShipmentController extends Controller
{
    public function __construct(private readonly ShippingService $shipping) {}

    /** The order's shipment, if any, and what the booking form starts with. */
    public function show(Order $order): JsonResponse
    {
        return response()->json([
            'data' => $order->shipment ? new ShipmentResource($order->shipment) : null,
            'defaults' => $this->shipping->defaults($order),
        ]);
    }

    public function store(BookShipmentRequest $request, Order $order): JsonResponse
    {
        try {
            $shipment = $this->shipping->book($order, $request->validated('provider'), $request->validated());
        } catch (ShippingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return (new ShipmentResource($shipment))->response()->setStatusCode(201);
    }

    public function destroy(Order $order): JsonResponse
    {
        try {
            $this->shipping->discard($order);
        } catch (ShippingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => __('shipping.discarded')]);
    }
}
