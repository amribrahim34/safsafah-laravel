<?php

namespace App\Listeners;

use App\Events\OrderCreated;
use App\Models\DeviceToken;
use App\Services\Push\CustomerPush;

/** Tells the customer's app that the order arrived. */
class SendOrderPush
{
    public function __construct(private readonly CustomerPush $push) {}

    public function handle(OrderCreated $event): void
    {
        $id = $event->order->id;
        $userId = $event->order->user_id;
        if (! $userId) {
            return;
        }

        $this->push->later(fn () => $this->push->toDevices(
            DeviceToken::where('user_id', $userId)->get(),
            fn (string $locale) => $locale === 'en'
                ? ['We got your order', "Order #{$id} is with us and will be confirmed soon."]
                : ['استلمنا طلبك', "طلبك #{$id} وصلنا وهنأكده قريب."],
            '/account',
        ));
    }
}
