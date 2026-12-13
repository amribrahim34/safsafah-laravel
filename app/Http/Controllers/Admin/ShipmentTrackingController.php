<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ShippingException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\ShipmentResource;
use App\Models\Order;
use App\Services\Shipping\ShipmentTracker;
use Illuminate\Http\JsonResponse;

class ShipmentTrackingController extends Controller
{
    public function __construct(private readonly ShipmentTracker $tracker) {}

    /** Asks the carrier for news now, ignoring the cache. */
    public function store(Order $order): ShipmentResource|JsonResponse
    {
        if (! $order->shipment) {
            return response()->json(['message' => __('shipping.no_shipment')], 404);
        }

        try {
            return new ShipmentResource($this->tracker->refresh($order->shipment, force: true));
        } catch (ShippingException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
