<?php

namespace App\Mail;

use App\Enums\OrderStatusEnum;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the customer their order moved to a status they care about (Arabic, RTL).
 */
class OrderStatusUpdatedMail extends Mailable
{
    use Queueable, SerializesModels;

    /** Statuses worth an email to the customer, with their Arabic label and message. */
    private const NOTIFIABLE = [
        'CONFIRMED' => ['تم التأكيد', 'تم تأكيد طلبك وبنجهزه دلوقتي.'],
        'SHIPPED' => ['تم الشحن', 'طلبك اتشحن وفي الطريق ليك! هيوصلك خلال أيام قليلة.'],
        'COMPLETED' => ['تم التوصيل', 'طلبك اتسلم. نتمنى المنتجات تعجبك، ويسعدنا تقييمك على الموقع.'],
        'CANCELED' => ['تم الإلغاء', 'تم إلغاء طلبك. لو ده حصل بالغلط أو عندك أي سؤال، راسلنا وهنساعدك.'],
        'REFUNDED' => ['تم الاسترداد', 'تم استرداد قيمة طلبك.'],
    ];

    public Order $order;

    public function __construct(Order $order, public string $status)
    {
        $this->order = $order->loadMissing('user');
    }

    public static function shouldNotify(string $status): bool
    {
        return array_key_exists($status, self::NOTIFIABLE);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'طلبك #'.$this->order->id.': '.$this->label().' — صفصافة',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.orders.status-updated',
            with: [
                'statusLabel' => $this->label(),
                'statusMessage' => self::NOTIFIABLE[$this->status][1]
                    ?? 'حالة طلبك اتغيرت إلى: '.$this->label(),
            ],
        );
    }

    private function label(): string
    {
        return self::NOTIFIABLE[$this->status][0]
            ?? (OrderStatusEnum::tryFrom($this->status)?->label() ?? $this->status);
    }
}
