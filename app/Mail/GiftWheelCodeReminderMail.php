<?php

namespace App\Mail;

use App\Models\GiftWheelSpin;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/**
 * "Your lucky-wheel code is about to expire" reminder (Arabic, RTL). When the customer has products
 * waiting in their cart or wishlist, they are listed under the code with a button each.
 */
class GiftWheelCodeReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  Collection<int, \App\Models\Product>  $products  Cart items first, then wishlist, already limited.
     */
    public function __construct(
        public GiftWheelSpin $spin,
        public Collection $products,
        public bool $hasCartItems = false,
    ) {}

    /** Whole days left until the code expires, at least 1. */
    public function daysLeft(): int
    {
        $hours = now()->diffInHours($this->spin->expires_at, false);

        return max(1, (int) ceil($hours / 24));
    }

    public function envelope(): Envelope
    {
        $days = $this->daysLeft();
        $when = match (true) {
            $days === 1 => 'بكرة',
            $days === 2 => 'بعد يومين',
            $days <= 10 => "بعد {$days} أيام",
            default => "بعد {$days} يوم",
        };

        return new Envelope(subject: "كود خصمك هينتهي {$when} — استخدمه قبل ما يضيع");
    }

    public function content(): Content
    {
        $frontend = config('mail.store.frontend_url');

        return new Content(
            view: 'emails.gift-wheel-reminder',
            with: [
                'daysLeft' => $this->daysLeft(),
                'shopUrl' => $frontend.($this->hasCartItems ? '/ar/cart' : '/ar/catalog'),
                'productUrl' => fn ($product) => $frontend.'/ar/product/'.rawurlencode((string) ($product->slug_ar ?: $product->id)),
            ],
        );
    }
}
