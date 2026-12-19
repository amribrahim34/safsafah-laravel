<?php

namespace App\Console\Commands;

use App\Mail\GiftWheelCodeReminderMail;
use App\Models\GiftWheelSpin;
use App\Models\Product;
use App\Models\User;
use App\Services\GiftWheel\GiftWheelService;
use App\Services\Mail\StoreMailer;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class SendGiftWheelExpiryReminders extends Command
{
    /** Reminder goes out once a code has this many days or fewer left. */
    public const DAYS_BEFORE_EXPIRY = 5;

    /** Most products shown in the email. */
    public const MAX_PRODUCTS = 4;

    protected $signature = 'gift-wheel:send-expiry-reminders';

    protected $description = 'Email each lucky-wheel winner, once, when their unused promo code is about to expire';

    public function handle(GiftWheelService $wheel, StoreMailer $mailer): int
    {
        $sent = 0;

        GiftWheelSpin::query()
            ->whereNotNull('code')
            ->whereNull('expiry_reminder_sent_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addDays(self::DAYS_BEFORE_EXPIRY))
            ->with(['user', 'promoCode'])
            ->orderBy('id')
            ->chunkById(100, function ($spins) use ($wheel, $mailer, &$sent) {
                foreach ($spins as $spin) {
                    // Used up, switched off or already expired: nothing to remind about.
                    if ($wheel->codeStatus($spin) !== 'active') {
                        continue;
                    }

                    // Claim the spin first, so a retry or an overlapping run can never mail it twice.
                    $claimed = GiftWheelSpin::whereKey($spin->id)
                        ->whereNull('expiry_reminder_sent_at')
                        ->update(['expiry_reminder_sent_at' => now()]);

                    if (! $claimed) {
                        continue;
                    }

                    $user = $spin->user ?? User::where('email', $spin->email)->first();
                    [$products, $hasCartItems] = $this->waitingProducts($user);

                    if ($mailer->send($spin->email, new GiftWheelCodeReminderMail($spin, $products, $hasCartItems), immediately: true)) {
                        $sent++;
                    }
                }
            });

        $this->info("Sent {$sent} gift wheel expiry reminder(s).");

        return self::SUCCESS;
    }

    /**
     * Available products from the customer's cart, then their wishlist, without repeats.
     *
     * @return array{0: Collection<int, Product>, 1: bool} the products, and whether any came from the cart
     */
    private function waitingProducts(?User $user): array
    {
        if (! $user) {
            return [collect(), false];
        }

        $cart = Product::query()
            ->where('is_available', true)
            ->whereIn('id', $user->cart?->items()->pluck('product_id') ?? [])
            ->limit(self::MAX_PRODUCTS)
            ->get();

        $wishlist = Product::query()
            ->where('is_available', true)
            ->whereIn('id', $user->wishList()->pluck('product_id'))
            ->whereNotIn('id', $cart->pluck('id'))
            ->limit(self::MAX_PRODUCTS)
            ->get();

        return [$cart->concat($wishlist)->take(self::MAX_PRODUCTS)->values(), $cart->isNotEmpty()];
    }
}
