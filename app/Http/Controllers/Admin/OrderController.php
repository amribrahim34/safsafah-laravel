<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\ManualOrderService;
use App\Services\Admin\OrderService;
use App\Http\Requests\Admin\ManualOrderQuoteRequest;
use App\Http\Requests\Admin\StoreManualOrderRequest;
use App\Support\EgyptianMobile;
use Illuminate\Http\Request;
use App\Http\Requests\Admin\GetOrdersRequest;
use App\Http\Requests\Admin\UpdateOrderRequest;
use App\Http\Resources\Admin\OrderResource;

class OrderController extends Controller
{
    public function __construct(private OrderService $orderService)
    {
    }

    /**
     * Display a listing of the resource.
     */
    public function index(GetOrdersRequest $request)
    {
        $orders = $this->orderService->getAllOrdersPagenated(
            $request->search,
            $request->status,
            $request->integer('user_id') ?: null,
            $request->integer('per_page') ?: null,
            $request->boolean('gift'),
        );
        return OrderResource::collection($orders);
    }

    /** Records an order for a customer (e.g. taken on WhatsApp). */
    public function store(StoreManualOrderRequest $request, ManualOrderService $manualOrders)
    {
        $order = $manualOrders->create($request->validated());

        return (new OrderResource($order))->response()->setStatusCode(201);
    }

    /** The totals of a manual order, before it is saved. */
    public function quote(ManualOrderQuoteRequest $request, ManualOrderService $manualOrders)
    {
        return response()->json($manualOrders->quote($request->validated()));
    }

    /** The account behind a mobile number, so the order form can fill itself in. */
    public function customer(Request $request, ManualOrderService $manualOrders)
    {
        $mobile = EgyptianMobile::normalize($request->query('mobile'));
        $customer = $mobile ? $manualOrders->findCustomer($mobile) : null;

        return response()->json([
            'mobile' => $mobile,
            'customer' => $customer ? [
                ...$customer->only('id', 'name', 'email', 'mobile'),
                'addresses' => $customer->addresses()->latest('id')->get(['id', 'name', 'details', 'notes']),
            ] : null,
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $order = $this->orderService->getOrder($id);
        return new OrderResource($order);
    }

    public function confirmPayment(int $order)
    {
        return new OrderResource($this->orderService->confirmPayment($order));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateOrderRequest $request, string $id)
    {
        $order = $this->orderService->updateOrderStatus($id, $request->status);
        return new OrderResource($order);
    }
}
