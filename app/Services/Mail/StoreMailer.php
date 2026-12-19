<?php

namespace App\Services\Mail;

use App\Support\EmailAddress;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The one way the store sends transactional email.
 *
 * - Skips placeholder and dummy addresses (see EmailAddress::isDeliverable()).
 * - Never lets mail break the request: during an HTTP request the email is sent after the
 *   response has gone to the client, and any transport error is logged, not thrown.
 * - With mail.store.queue enabled, the email is pushed to the queue instead (needs a worker).
 */
class StoreMailer
{
    public function __construct(private readonly Application $app) {}

    /**
     * @param  bool  $immediately  Deliver now instead of after the response; for scheduled commands.
     * @return bool Whether the email was accepted for delivery (false when the address was skipped).
     */
    public function send(?string $to, Mailable $mailable, bool $immediately = false): bool
    {
        if (! EmailAddress::isDeliverable($to)) {
            Log::info('Store email skipped: address is not deliverable', ['mailable' => $mailable::class]);

            return false;
        }

        $done = false;
        $deliver = function () use ($to, $mailable, &$done): void {
            // Terminating callbacks can run more than once in one process (e.g. several requests in a test).
            if ($done) {
                return;
            }
            $done = true;

            try {
                if (config('mail.store.queue')) {
                    Mail::to($to)->queue($mailable);
                } else {
                    Mail::to($to)->send($mailable);
                }
            } catch (Throwable $e) {
                Log::error('Store email failed', [
                    'mailable' => $mailable::class,
                    'error' => $e->getMessage(),
                ]);
            }
        };

        // Artisan commands and queue workers have no response to wait for: send right away.
        if ($immediately || ($this->app->runningInConsole() && ! $this->app->runningUnitTests())) {
            $deliver();
        } else {
            $this->app->terminating($deliver);
        }

        return true;
    }
}
