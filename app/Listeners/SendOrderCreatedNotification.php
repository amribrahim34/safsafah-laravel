<?php

namespace App\Listeners;

use App\Events\OrderCreated;
use App\Mail\OrderCreatedMail;
use App\Services\Mail\StoreMailer;

/**
 * Tells the store's own inbox about every new order.
 */
class SendOrderCreatedNotification
{
    public function __construct(private readonly StoreMailer $mailer) {}

    public function handle(OrderCreated $event): void
    {
        $this->mailer->send(
            config('mail.store.admin_order_address'),
            new OrderCreatedMail($event->order, forAdmin: true),
        );
    }
}
