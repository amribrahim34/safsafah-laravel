<?php

namespace App\Http\Controllers\Website;

use App\Exceptions\PromoCodeException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\Order\GuestOrderRequest;
use App\Http\Requests\Website\Order\GuestQuoteRequest;
use App\Http\Requests\Website\Order\StoreOrderRequest;
use App\Http\Resources\Website\OrderResource;
use App\Http\Resources\Website\UserResource;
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
            $order = $this->orderService->createOrder($request->user(), $request->validated(), withCartBoxes: true);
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

    /** The price of a guest order with a promo code, before the order is placed. */
    public function guestQuote(GuestQuoteRequest $request)
    {
        $totals = $this->guestOrderService->quote($request->validated());

        return response()->json([
            'code'     => strtoupper(trim($request->validated('promoCode'))),
            'subtotal' => (float) $totals['subtotal'],
            'discount' => (float) $totals['discount'],
            'shipping' => (float) $totals['shipping'],
            'packaging' => (float) $totals['packaging'],
            'total'    => (float) $totals['total'],
        ]);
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
        } catch (PromoCodeException | ValidationException $e) {
            throw $e; // 422 with the reason under `code` or the field
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }
}
