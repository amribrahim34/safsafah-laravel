<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\Order\GuestOrderRequest;
use App\Http\Requests\App\Order\StoreOrderRequest;
use App\Http\Resources\App\OrderResource;
use App\Http\Resources\App\UserResource;
use App\Services\Website\OrderService;
use App\Services\Website\Orders\GuestOrderService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(
        protected OrderService $orderService,
        protected GuestOrderService $guestOrderService,
    ) {
    }

    public function index(Request $request)
    {
        $perPage = $request->query('size', 10);
        $statuses = OrderService::parseStatusFilter($request->query('status'));
        $orders = $this->orderService->getOrders($request->user(), $perPage, $statuses);

        return OrderResource::collection($orders)->additional([
            'status_counts' => $this->orderService->getStatusCounts($request->user()),
        ]);
    }

    public function store(StoreOrderRequest $request)
    {
        try {
            $order = $this->orderService->createOrder($request->user(), $request->validated());
            return new OrderResource($order);
        } catch (ValidationException $e) {
            throw $e; // 422 with the reason under its field
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    public function show(Request $request, $id)
    {
        try {
            $order = $this->orderService->getOrderById($id, $request->user()->id);
            return new OrderResource($order);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }
    }

    public function cancel(Request $request, $id)
    {
        try {
            $this->orderService->cancelOrder($id, $request->user()->id);
            return response()->json(['message' => __('messages.order_canceled')]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }
    }

    public function guestOrder(GuestOrderRequest $request)
    {
        try {
            $result = $this->guestOrderService->create($request->validated());
            return response()->json([
                'user'  => $result['user'] ? new UserResource($result['user']) : null,
                'order' => new OrderResource($result['order']),
                'token' => $result['token'],
            ], 201);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }
}
