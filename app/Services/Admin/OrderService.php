<?php

namespace App\Services\Admin;

use App\Events\OrderStatusChanged;
use App\Models\Order;

class OrderService
{
    public function getAllOrdersPagenated($search = null, $status = null, $userId = null, $perPage = null)
    {
        return Order::query()
            ->with(['user', 'items.product', 'address', 'promoCode', 'payment', 'crmActivities'])
            ->search($search)
            ->when($status, function ($q) use ($status) {
                $q->where('status', $status);
            })
            ->when($userId, function ($q) use ($userId) {
                $q->where('user_id', $userId);
            })
            ->latest()
            ->paginate($perPage ?: 10);
    }

    public function getOrder($id)
    {
        return Order::with(['user', 'items.product', 'address', 'promoCode', 'payment', 'crmActivities'])->findOrFail($id);
    }

    public function updateOrderStatus($id, $status)
    {
        $order = Order::findOrFail($id);
        $oldStatus = $order->status;
        $order->update(['status' => $status]);
        OrderStatusChanged::dispatch($order, $oldStatus, $status);
        return $order;
    }
}
