<?php

namespace App\Listeners;

use App\Events\OrderStatusChanged;
use App\Mail\OrderStatusUpdatedMail;
use App\Services\Mail\StoreMailer;

/**
 * Emails the customer when the admin moves their order to confirmed, shipped, delivered,
 * canceled or refunded. Other statuses (processing, on hold, ...) stay internal.
 */
class SendOrderStatusUpdateToCustomer
{
    public function __construct(private readonly StoreMailer $mailer) {}

    public function handle(OrderStatusChanged $event): void
    {
        if ($event->oldStatus === $event->newStatus || ! OrderStatusUpdatedMail::shouldNotify($event->newStatus)) {
            return;
        }

        $order = $event->order->loadMissing('user');

        $this->mailer->send($order->user?->email, new OrderStatusUpdatedMail($order, $event->newStatus));
    }
}
