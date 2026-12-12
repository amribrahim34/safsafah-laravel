<?php

namespace App\Services\Push;

use App\Enums\OrderStatusEnum;
use App\Models\Address;
use App\Models\DeviceToken;
use App\Models\User;

/**
 * The FCM topics Safsafah uses, and which of them a device belongs in.
 *
 * Every device is in exactly one topic of each group (language, account, care is optional,
 * orders only for signed-in users, region only when an address is known), so the admin can
 * target e.g. "buyers in Cairo who read Arabic" with an FCM condition.
 */
class PushTopics
{
    public const ALL = 'all';

    /** Orders in these statuses don't make someone a buyer. */
    private const NOT_PURCHASES = [
        OrderStatusEnum::CANCELED->value,
        OrderStatusEnum::FAILED->value,
        OrderStatusEnum::REFUNDED->value,
    ];

    /**
     * key => [group, Arabic label, English label]
     *
     * @return array<string, array{group: string, label_ar: string, label_en: string}>
     */
    public static function catalog(): array
    {
        return [
            'all' => ['group' => 'general', 'label_ar' => 'كل الأجهزة', 'label_en' => 'All devices'],
            'lang_ar' => ['group' => 'language', 'label_ar' => 'التطبيق بالعربي', 'label_en' => 'App in Arabic'],
            'lang_en' => ['group' => 'language', 'label_ar' => 'التطبيق بالإنجليزي', 'label_en' => 'App in English'],
            'guests' => ['group' => 'account', 'label_ar' => 'زوار مش مسجلين دخول', 'label_en' => 'Guests (signed out)'],
            'registered' => ['group' => 'account', 'label_ar' => 'مسجلين دخول', 'label_en' => 'Signed-in users'],
            'buyers' => ['group' => 'orders', 'label_ar' => 'اشتروا قبل كده', 'label_en' => 'Bought before'],
            'repeat_buyers' => ['group' => 'orders', 'label_ar' => 'اشتروا مرتين أو أكتر', 'label_en' => 'Bought 2+ times'],
            'no_orders' => ['group' => 'orders', 'label_ar' => 'مسجلين ومشتروش لسه', 'label_en' => 'Signed in, no order yet'],
            'care_skin' => ['group' => 'care', 'label_ar' => 'مهتمين بالبشرة (من البروفايل)', 'label_en' => 'Skin care profile'],
            'care_hair' => ['group' => 'care', 'label_ar' => 'مهتمين بالشعر (من البروفايل)', 'label_en' => 'Hair care profile'],
            'region_cairo' => ['group' => 'region', 'label_ar' => 'القاهرة', 'label_en' => 'Cairo'],
            'region_giza' => ['group' => 'region', 'label_ar' => 'الجيزة', 'label_en' => 'Giza'],
            'region_alexandria' => ['group' => 'region', 'label_ar' => 'الإسكندرية', 'label_en' => 'Alexandria'],
            'region_other' => ['group' => 'region', 'label_ar' => 'محافظات تانية', 'label_en' => 'Other governorates'],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::catalog());
    }

    public static function exists(string $topic): bool
    {
        return array_key_exists($topic, self::catalog());
    }

    /** Name on FCM (with the optional per-environment prefix). */
    public static function fcmName(string $topic): string
    {
        return config('services.fcm.topic_prefix', '').$topic;
    }

    /**
     * Topics a device should be subscribed to right now.
     *
     * @return list<string>
     */
    public function forToken(DeviceToken $token, ?array $userFacts = null): array
    {
        $topics = [self::ALL, $token->locale === 'en' ? 'lang_en' : 'lang_ar'];

        $user = $token->user_id ? ($token->relationLoaded('user') ? $token->user : User::find($token->user_id)) : null;
        if (! $user) {
            $topics[] = 'guests';

            return $topics;
        }

        $topics[] = 'registered';
        $facts = $userFacts ?? $this->userFacts($user);

        if ($facts['orders'] >= 2) {
            array_push($topics, 'buyers', 'repeat_buyers');
        } elseif ($facts['orders'] === 1) {
            $topics[] = 'buyers';
        } else {
            $topics[] = 'no_orders';
        }

        if ($facts['skin']) {
            $topics[] = 'care_skin';
        }
        if ($facts['hair']) {
            $topics[] = 'care_hair';
        }
        if ($facts['region']) {
            $topics[] = 'region_'.$facts['region'];
        }

        return $topics;
    }

    /**
     * What we know about a user that decides their topics (read once per user, shared by their devices).
     *
     * @return array{orders: int, skin: bool, hair: bool, region: ?string}
     */
    public function userFacts(User $user): array
    {
        $orders = $user->orders()->whereNotIn('status', self::NOT_PURCHASES)->count();

        $skin = false;
        $hair = false;
        $profile = $user->beautyProfile()->first();
        if ($profile) {
            $skin = $profile->skin_type_id !== null || $profile->skinConcerns()->exists();
            $hair = $profile->getAttribute('hair_type_id') !== null || $profile->hairConcerns()->exists();
        }

        $address = $user->addresses()->latest('updated_at')->latest('id')->first();

        return [
            'orders' => min($orders, 2),
            'skin' => $skin,
            'hair' => $hair,
            'region' => $address ? self::regionOf($address) : null,
        ];
    }

    /**
     * cairo | giza | alexandria | other, from the address text first, then its map pin.
     * Addresses are free text, so this is a best guess; "other" means we have an address
     * that matched none of the three.
     */
    public static function regionOf(Address $address): string
    {
        $text = self::normalize($address->name.' '.$address->details);

        $keywords = [
            // Checked in this order: "6 October" and "Sheikh Zayed" are Giza even though
            // people often write "Cairo" next to them.
            'alexandria' => ['اسكندريه', 'الاسكندريه', 'اسكندرية', 'سموحه', 'سيدي بشر', 'العجمي', 'المنتزه', 'alexandria', 'alex ', 'smouha', 'agami'],
            'giza' => ['الجيزه', 'جيزه', 'الهرم', 'فيصل', 'الدقي', 'المهندسين', 'العجوزه', 'اكتوبر', 'الشيخ زايد', 'امبابه', 'بولاق الدكرور', 'حدائق الاهرام', 'giza', 'dokki', 'mohandessin', 'mohandeseen', 'october', 'sheikh zayed', 'haram', 'faisal'],
            'cairo' => ['القاهره', 'قاهره', 'مدينه نصر', 'مصر الجديده', 'المعادي', 'التجمع', 'الرحاب', 'مدينتي', 'الشروق', 'العبور', 'شبرا', 'حلوان', 'المقطم', 'الزمالك', 'وسط البلد', 'عين شمس', 'المرج', 'المطريه', 'cairo', 'nasr city', 'heliopolis', 'maadi', 'tagamoa', 'rehab', 'madinaty', 'shorouk', 'obour', 'zamalek', 'mokattam', 'helwan', 'shubra'],
        ];

        foreach ($keywords as $region => $words) {
            foreach ($words as $word) {
                if (str_contains($text, self::normalize($word, pad: false))) {
                    return $region;
                }
            }
        }

        $lat = $address->latitude;
        $lng = $address->longitude;
        if ($lat !== null && $lng !== null && ((float) $lat !== 0.0 || (float) $lng !== 0.0)) {
            $lat = (float) $lat;
            $lng = (float) $lng;
            if ($lat >= 30.95 && $lat <= 31.35 && $lng >= 29.55 && $lng <= 30.15) {
                return 'alexandria';
            }
            if ($lat >= 29.75 && $lat <= 30.2 && $lng >= 30.75 && $lng < 31.225) {
                return 'giza';
            }
            if ($lat >= 29.75 && $lat <= 30.3 && $lng >= 31.225 && $lng <= 31.8) {
                return 'cairo';
            }
        }

        return 'other';
    }

    private static function normalize(?string $text, bool $pad = true): string
    {
        $text = mb_strtolower((string) $text);
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', '٦' => '6']);
        if (! $pad) {
            return $text;
        }
        // Punctuation (، - , /) becomes a space so "alex," still ends a word.
        $text = preg_replace('/[\p{P}\p{S}]+/u', ' ', $text);

        return ' '.preg_replace('/\s+/u', ' ', $text).' ';
    }
}
