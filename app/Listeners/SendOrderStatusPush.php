<?php

namespace App\Listeners;

use App\Events\OrderStatusChanged;
use App\Models\DeviceToken;
use App\Services\Push\CustomerPush;

/** The same statuses the customer is emailed about, as a push. */
class SendOrderStatusPush
{
    /** status => [ar title, ar body, en title, en body] */
    private const TEXTS = [
        'CONFIRMED' => ['تم تأكيد طلبك', 'طلبك #:id اتأكد وبنجهزه.', 'Order confirmed', 'Order #:id is confirmed and being prepared.'],
        'SHIPPED' => ['طلبك اتشحن', 'طلبك #:id في الطريق ليك.', 'Order shipped', 'Order #:id is on its way.'],
        'COMPLETED' => ['طلبك وصل', 'طلبك #:id اتسلم.', 'Order delivered', 'Order #:id was delivered.'],
        'CANCELED' => ['تم إلغاء طلبك', 'طلبك #:id اتلغى.', 'Order canceled', 'Order #:id was canceled.'],
        'REFUNDED' => ['تم الاسترداد', 'تم استرداد قيمة طلبك #:id.', 'Order refunded', 'Order #:id was refunded.'],
    ];

    public function __construct(private readonly CustomerPush $push) {}

    public function handle(OrderStatusChanged $event): void
    {
        $texts = self::TEXTS[$event->newStatus] ?? null;
        $userId = $event->order->user_id;
        if (! $texts || ! $userId || $event->oldStatus === $event->newStatus) {
            return;
        }

        $id = $event->order->id;
        $this->push->later(fn () => $this->push->toDevices(
            DeviceToken::where('user_id', $userId)->get(),
            fn (string $locale) => array_map(
                fn (string $text) => str_replace(':id', (string) $id, $text),
                array_slice($texts, $locale === 'en' ? 2 : 0, 2),
            ),
            '/account',
        ));
    }
}
