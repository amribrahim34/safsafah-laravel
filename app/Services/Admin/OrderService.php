<?php

namespace App\Services\Admin;

use App\Events\OrderStatusChanged;
use App\Models\Order;
use App\Models\OrderBox;
use App\Support\GiftBoxes;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function getAllOrdersPagenated($search = null, $status = null, $userId = null, $perPage = null, bool $giftOnly = false)
    {
        $giftOnly = $giftOnly && GiftBoxes::ready();

        return Order::query()
            ->with(['user', 'items.product', 'address', 'promoCode', 'payment', 'crmActivities', ...Order::boxRelations()])
            // Grouped: an unbracketed OR in the search would let other filters slip.
            ->when($search, fn ($q) => $q->where(fn ($q) => $q->search($search)))
            ->when($status, function ($q) use ($status) {
                $q->where('status', $status);
            })
            ->when($userId, function ($q) use ($userId) {
                $q->where('user_id', $userId);
            })
            // Gift orders: the soonest occasion first.
            ->when($giftOnly, fn ($q) => $q->whereHas('boxes')->orderBy(
                OrderBox::query()->selectRaw('MIN(needed_by)')->whereColumn('order_boxes.order_id', 'orders.id')
            ))
            ->latest()
            ->paginate($perPage ?: 10);
    }

    public function getOrder($id)
    {
        return Order::with(['user', 'items.product', 'address', 'promoCode', 'payment', 'crmActivities', ...Order::boxRelations()])->findOrFail($id);
    }

    /** A transfer (InstaPay, wallet) checked by hand. It marks the money received and nothing else. */
    public function confirmPayment(int $id): Order
    {
        $payment = Order::findOrFail($id)->payment;

        if (! $payment || $payment->payment_method !== 'ONLINE' || $payment->payment_status === 'PAID') {
            throw ValidationException::withMessages(['payment' => 'الطلب ده مش مستني تأكيد تحويل.']);
        }

        $payment->update(['payment_status' => 'PAID', 'verified_at' => now()]);

        return $this->getOrder($id);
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
