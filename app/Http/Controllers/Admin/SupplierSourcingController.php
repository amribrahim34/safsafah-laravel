<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\PendingOrdersSourcingResource;
use App\Http\Resources\Admin\SupplierPlanResource;
use App\Services\Admin\SupplierSourcingService;

class SupplierSourcingController extends Controller
{
    public function __construct(protected SupplierSourcingService $service)
    {
    }

    /**
     * Products (and quantities) still to buy for unshipped orders, grouped by supplier.
     */
    public function pendingOrders()
    {
        return new PendingOrdersSourcingResource($this->service->getPendingOrdersSourcing());
    }

    /**
     * Which suppliers can provide one order, and what it would cost from each.
     */
    public function order(string $order)
    {
        return SupplierPlanResource::collection($this->service->getOrderAvailability($order));
    }
}
