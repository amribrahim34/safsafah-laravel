<?php

namespace App\Services\Push;

use App\Models\DeviceToken;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Automatic pushes to particular customers' devices. Never breaks what triggered them. */
class CustomerPush
{
    public function __construct(private readonly FcmClient $fcm, private readonly Application $app) {}

    /**
     * @param  iterable<DeviceToken>  $devices
     * @param  Closure(string): array{0: string, 1: string}  $content  Title and body for a locale.
     * @return int How many devices took the message.
     */
    public function toDevices(iterable $devices, Closure $content, string $link, ?string $image = null): int
    {
        if (! $this->fcm->isConfigured()) {
            return 0;
        }

        $delivered = 0;
        foreach ($devices as $device) {
            try {
                [$title, $body] = $content($device->locale === 'en' ? 'en' : 'ar');
                $result = $this->fcm->send(['token' => $device->token], PushMessage::build($title, $body, $image, $link));
            } catch (Throwable $e) {
                Log::warning('Customer push failed', ['error' => $e->getMessage()]);

                continue;
            }

            if ($result['ok']) {
                $delivered++;
            } elseif ($result['unregistered']) {
                $device->delete();
            }
        }

        return $delivered;
    }

    /** Runs after the response in web requests, so FCM never slows checkout or the admin. */
    public function later(Closure $send): void
    {
        $done = false;
        $once = function () use ($send, &$done): void {
            // Terminating callbacks can run more than once in one process.
            if (! $done) {
                $done = true;
                rescue($send);
            }
        };

        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            $once();
        } else {
            $this->app->terminating($once);
        }
    }
}
