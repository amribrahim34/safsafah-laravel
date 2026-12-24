<?php

namespace App\Providers;

use App\Models\Address;
use App\Models\BeautyProfile;
use App\Models\CollaboratorCommission;
use App\Models\CollaboratorPayout;
use App\Models\Order;
use App\Models\Shipment;
use App\Observers\AccountingPostingObserver;
use App\Observers\PushAudienceObserver;
use App\Services\Push\FcmClient;
use App\Services\Push\PushAudience;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FcmClient::class);
        // One per request: collects which users/devices need a push topic re-sync.
        $this->app->scoped(PushAudience::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        Order::observe(PushAudienceObserver::class);
        Address::observe(PushAudienceObserver::class);
        BeautyProfile::observe(PushAudienceObserver::class);

        // The ledger follows shipments, commissions and payouts (orders have their own observer).
        Shipment::observe(AccountingPostingObserver::class);
        CollaboratorCommission::observe(AccountingPostingObserver::class);
        CollaboratorPayout::observe(AccountingPostingObserver::class);
    }

    /**
     * Limits for POST orders/guest, which is public and finds-or-creates an account by mobile.
     * The limit is per mobile number (the guest's identity at this endpoint), so repeated
     * attempts against one number are slowed without affecting other customers. Other
     * endpoints are not throttled by this limiter.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('guest-orders', function (Request $request) {
            $key = 'guest-order:'.$this->guestMobileKey($request);

            $tooMany = function () {
                return response()->json(['message' => __('messages.too_many_guest_orders')], 429);
            };

            return [
                Limit::perMinute(5)->by($key)->response($tooMany),
                Limit::perHour(20)->by($key)->response($tooMany),
            ];
        });

        // POST orders/guest/quote: public and says whether a code exists, so slow down guessing.
        RateLimiter::for('promo-quote', function (Request $request) {
            return [
                Limit::perMinute(15)->by('promo-quote:'.$request->ip()),
                Limit::perHour(100)->by('promo-quote-h:'.$request->ip()),
            ];
        });

        // POST gift-wheel/spin: a few tries per IP, so one visitor can't farm codes with many emails.
        RateLimiter::for('gift-wheel-spin', function (Request $request) {
            return Limit::perHour(5)->by('gift-wheel:' . $request->ip())->response(function () {
                return response()->json(['message' => __('website/gift_wheel.too_many')], 429);
            });
        });

        // POST auth/google: each call makes a request to Google, so limit per client IP. Kept loose
        // because many mobile customers share one IP (carrier NAT).
        RateLimiter::for('google-auth', function (Request $request) {
            return [
                Limit::perMinute(20)->by('google-auth:'.$request->ip()),
                Limit::perHour(200)->by('google-auth:'.$request->ip()),
            ];
        });

        // POST products/{product}/stock-alert: public, so it can't be used to flood addresses.
        RateLimiter::for('stock-alerts', function (Request $request) {
            return [
                Limit::perMinute(10)->by('stock-alerts:'.$request->ip()),
                Limit::perHour(30)->by('stock-alerts-h:'.$request->ip()),
            ];
        });

        // POST/DELETE app/devices: public (guests register too), so limit per client IP.
        RateLimiter::for('push-devices', function (Request $request) {
            return Limit::perMinute(30)->by('push-devices:'.$request->ip());
        });

        // POST auth/forgot-password and auth/reset-password: slow down guessing and email flooding,
        // per client IP and per email/mobile asked about.
        RateLimiter::for('password-reset', function (Request $request) {
            $tooMany = fn () => response()->json(['message' => __('website/auth.too_many_reset_attempts')], 429);
            $who = strtolower(trim((string) ($request->input('email') ?: $request->input('mobile'))));

            return [
                Limit::perMinute(5)->by('password-reset-ip:'.$request->ip())->response($tooMany),
                Limit::perHour(30)->by('password-reset-ip-h:'.$request->ip())->response($tooMany),
                Limit::perHour(5)->by('password-reset-who:'.sha1($who))->response($tooMany),
            ];
        });
    }

    /**
     * Same number written differently (0101…, +20101…, Arabic digits) shares one counter.
     * Falls back to the client IP when no mobile was sent.
     */
    private function guestMobileKey(Request $request): string
    {
        $mobile = strtr((string) $request->input('customerMobile', ''), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        $digits = preg_replace('/\D+/', '', $mobile) ?? '';

        return strlen($digits) >= 10 ? substr($digits, -10) : 'ip:'.$request->ip();
    }
}
