<?php

namespace App\Services;

use App\Mail\BackInStockMail;
use App\Models\DeviceToken;
use App\Models\StockAlert;
use App\Services\Push\CustomerPush;
use App\Services\Push\FcmClient;
use App\Support\EmailAddress;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells waiting shoppers about products that are available again. Each request is tried once:
 * it is claimed before sending and never released.
 */
class StockAlertSender
{
    public function __construct(private readonly CustomerPush $push, private readonly FcmClient $fcm) {}

    /** @return int How many requests were handled. */
    public function sendDue(int $limit = 100): int
    {
        $canPush = $this->fcm->isConfigured();

        $due = StockAlert::waiting()
            ->whereHas('product', fn ($query) => $query->where('is_available', true))
            // Only the reachable: a mobile-only request is for staff and must not fill the batch.
            // Without FCM a device cannot be reached, so those wait rather than being used up.
            ->where(fn ($query) => $query->whereNotNull('email')
                ->when($canPush, fn ($reachable) => $reachable
                    ->orWhereNotNull('device_token')
                    ->orWhereHas('user.deviceTokens')))
            ->with(['product', 'user.deviceTokens'])
            ->oldest('id')
            ->limit($limit)
            ->get();

        $handled = 0;
        foreach ($due as $alert) {
            if (! StockAlert::waiting()->whereKey($alert->id)->update(['notified_at' => now()])) {
                continue;
            }

            $handled++;
            $this->email($alert);
            $this->notify($alert);
        }

        return $handled;
    }

    private function email(StockAlert $alert): void
    {
        if (! EmailAddress::isDeliverable($alert->email)) {
            return;
        }

        // Sent directly, not through StoreMailer: a command has no response to wait for.
        try {
            Mail::to($alert->email)->send(new BackInStockMail($alert));
        } catch (Throwable $e) {
            Log::error('Back-in-stock email failed', ['alert' => $alert->id, 'error' => $e->getMessage()]);
        }
    }

    private function notify(StockAlert $alert): void
    {
        $product = $alert->product;

        $this->push->toDevices(
            $this->devices($alert),
            fn (string $locale) => $locale === 'en'
                ? ['Back in stock', (string) $product->name_en]
                : ['رجع متوفر', (string) $product->name_ar],
            '/products/'.$product->slug_en,
            $product->image_url,
        );
    }

    /** The account's devices plus the one the request came from, each token once. */
    private function devices(StockAlert $alert): Collection
    {
        $devices = collect($alert->user?->deviceTokens ?? []);

        if ($alert->device_token) {
            $devices->push(DeviceToken::firstOrNew(['token' => $alert->device_token], ['locale' => $alert->locale]));
        }

        return $devices->unique('token')->values();
    }
}
