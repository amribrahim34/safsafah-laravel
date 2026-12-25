<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

/** The gift-box settings, and whether the feature's tables exist yet. */
final class GiftBoxes
{
    private static ?bool $ready = null;

    /**
     * True once the gift boxes migration has run. Every existing path (cart, orders, accounting) asks first, so a
     * deploy that lands before `php artisan migrate` behaves exactly as before.
     */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('order_boxes');
    }

    public static function forgetReady(): void
    {
        self::$ready = null;
    }

    /** @return array{packaging_price: float, packaging_cost: float, min_lead_days: int, prepay_details: ?string} */
    public static function settings(): array
    {
        $setting = Setting::query()->first();

        return [
            'packaging_price' => (float) ($setting?->gift_packaging_price ?? 140),
            'packaging_cost' => (float) ($setting?->gift_packaging_cost ?? 100),
            'min_lead_days' => (int) ($setting?->gift_min_lead_days ?? 10),
            'prepay_details' => filled($setting?->gift_prepay_details) ? trim($setting->gift_prepay_details) : null,
        ];
    }

    /** The soonest date a gift can be asked for, as a day in Cairo. */
    public static function earliestDate(?int $leadDays = null): string
    {
        return CarbonImmutable::now('Africa/Cairo')
            ->addDays($leadDays ?? self::settings()['min_lead_days'])
            ->toDateString();
    }
}
