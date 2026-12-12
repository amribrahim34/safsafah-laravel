<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Order confirmation (Arabic, RTL). The customer gets the thank-you version; the store's own
 * inbox gets the same summary headed "new order" with the customer's name and mobile.
 */
class OrderCreatedMail extends Mailable
{
    use Queueable, SerializesModels;

    public Order $order;

    public function __construct(Order $order, public bool $forAdmin = false)
    {
        $this->order = $order->loadMissing(['user', 'items.product', 'address', 'payment']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->forAdmin
                ? 'طلب جديد #'.$this->order->id.' — صفصافة'
                : 'تم استلام طلبك #'.$this->order->id.' — صفصافة',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.orders.created',
            with: [
                'paymentLabel' => self::paymentLabel($this->order->payment?->payment_method),
            ],
        );
    }

    public static function paymentLabel(?string $method): ?string
    {
        return match ($method) {
            null, '' => null,
            'CASH_ON_DELIVERY' => 'الدفع عند الاستلام',
            'ONLINE' => 'دفع إلكتروني',
            default => $method,
        };
    }
}
