<?php

namespace App\Listeners;

use App\Events\OrderCreated;
use App\Mail\OrderCreatedMail;
use App\Services\Mail\StoreMailer;

/**
 * Order confirmation for the customer, for every checkout path (website/app, signed-in/guest),
 * all of which dispatch OrderCreated once the order and its items are saved. Guest accounts
 * with a placeholder email are skipped by StoreMailer.
 */
class SendOrderConfirmationToCustomer
{
    public function __construct(private readonly StoreMailer $mailer) {}

    public function handle(OrderCreated $event): void
    {
        $order = $event->order->loadMissing('user');

        $this->mailer->send($order->user?->email, new OrderCreatedMail($order));
    }
}
