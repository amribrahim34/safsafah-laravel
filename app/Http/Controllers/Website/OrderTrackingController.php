<?php

namespace App\Http\Controllers\Website;

use App\Exceptions\ShippingException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Website\ShipmentTrackingResource;
use App\Models\Order;
use App\Services\Shipping\ShipmentTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderTrackingController extends Controller
{
    public function __construct(private readonly ShipmentTracker $tracker) {}

    public function show(Request $request, int $id): JsonResponse
    {
        $order = Order::where('user_id', $request->user()->id)->find($id);

        if (! $order) {
            return response()->json(['message' => __('messages.order_not_found')], 404);
        }

        $shipment = $order->shipment;

        if (! $shipment || ! $shipment->status->isBooked()) {
            return response()->json(['data' => null]);
        }

        // If the carrier is down, the customer still sees what was last known.
        $stale = false;

        try {
            $shipment = $this->tracker->refresh($shipment);
        } catch (ShippingException) {
            $stale = true;
        }

        return response()->json(['data' => new ShipmentTrackingResource($shipment), 'stale' => $stale]);
    }
}
