<?php

namespace App\Services\GiftWheel;

use App\Models\GiftWheelPrize;
use App\Models\GiftWheelSpin;
use App\Models\PromoCode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class GiftWheelService
{
    /** One spin per email and per account within this many days. */
    public const COOLDOWN_DAYS = 30;

    /** How long a won promo code stays valid. */
    public const CODE_VALID_DAYS = 7;

    /** No 0/O/1/I/L, so a code read off a screen is typed right. */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function isEnabled(): bool
    {
        $setting = Setting::first();

        return $setting === null || (bool) ($setting->gift_wheel_enabled ?? true);
    }

    /** @return Collection<int, GiftWheelPrize> Active slices in drawing order. */
    public function activePrizes(): Collection
    {
        return GiftWheelPrize::active()->ordered()->get();
    }

    /**
     * Picks a prize at random, each active prize's chance being its weight over the total weight.
     *
     * @param  Collection<int, GiftWheelPrize>  $prizes
     * @param  (callable(int, int): int)|null  $random  returns an integer in [min, max]; random_int by default
     */
    public function pickPrize(Collection $prizes, ?callable $random = null): GiftWheelPrize
    {
        $eligible = $prizes->filter(fn (GiftWheelPrize $p) => $p->is_active && $p->weight > 0)->values();
        $total = (int) $eligible->sum('weight');

        if ($total <= 0) {
            throw new RuntimeException('The gift wheel has no active prizes.');
        }

        $roll = ($random ?? random_int(...))(1, $total);

        foreach ($eligible as $prize) {
            $roll -= $prize->weight;
            if ($roll <= 0) {
                return $prize;
            }
        }

        return $eligible->last();
    }

    /** The latest spin by this email or this account within the cooldown, if any. */
    public function previousSpin(string $email, ?User $user): ?GiftWheelSpin
    {
        return GiftWheelSpin::query()
            ->where('created_at', '>=', now()->subDays(self::COOLDOWN_DAYS))
            ->where(function ($q) use ($email, $user) {
                $q->where('email', $email);
                if ($user) {
                    $q->orWhere('user_id', $user->id);
                }
            })
            ->latest('id')
            ->first();
    }

    /**
     * Spins the wheel once for this email/account, or returns their spin from the cooldown period.
     * Spins are serialised with a lock so a double click can't produce two spins.
     *
     * @return array{spin: GiftWheelSpin, already_spun: bool}
     */
    public function spin(string $email, ?User $user, ?string $mobile = null, ?string $ip = null, ?string $userAgent = null): array
    {
        $email = Str::lower(trim($email));

        return Cache::lock('gift-wheel-spin', 10)->block(5, function () use ($email, $user, $mobile, $ip, $userAgent) {
            if ($previous = $this->previousSpin($email, $user)) {
                return ['spin' => $previous, 'already_spun' => true];
            }

            $prize = $this->pickPrize($this->activePrizes());

            return DB::transaction(function () use ($prize, $email, $user, $mobile, $ip, $userAgent) {
                $promoCode = $prize->isWinning() ? $this->issuePromoCode($prize) : null;

                $spin = GiftWheelSpin::create([
                    'user_id' => $user?->id,
                    'email' => $email,
                    'mobile' => $mobile ?: $user?->mobile,
                    'gift_wheel_prize_id' => $prize->id,
                    'prize_label_ar' => $prize->label_ar,
                    'prize_label_en' => $prize->label_en,
                    'prize_type' => $prize->type,
                    'prize_value' => $prize->type === GiftWheelPrize::TYPE_NONE ? null : $prize->value,
                    'promo_code_id' => $promoCode?->id,
                    'code' => $promoCode?->code,
                    'expires_at' => $promoCode?->expiry_date,
                    'ip' => $ip,
                    'user_agent' => $userAgent ? Str::limit($userAgent, 500, '') : null,
                ]);

                return ['spin' => $spin, 'already_spun' => false];
            });
        });
    }

    /** 'active', 'used' or 'expired' for a spin that won a code; null when it won nothing. */
    public function codeStatus(GiftWheelSpin $spin): ?string
    {
        if ($spin->code === null) {
            return null;
        }

        $promo = $spin->promoCode;

        if ($promo && $promo->usage_limit && $promo->times_used >= $promo->usage_limit) {
            return 'used';
        }

        if (! $promo || ! $promo->active || $promo->expiry_date?->isPast()) {
            return 'expired';
        }

        return 'active';
    }

    /** Where the spin's prize sits on the wheel as currently drawn, or null if it is no longer shown. */
    public function sliceIndex(GiftWheelSpin $spin, Collection $prizes): ?int
    {
        $index = $prizes->search(fn (GiftWheelPrize $p) => $p->id === $spin->gift_wheel_prize_id);

        return $index === false ? null : $index;
    }

    /** A unique, single-use code worth the prize, valid for CODE_VALID_DAYS. */
    private function issuePromoCode(GiftWheelPrize $prize): PromoCode
    {
        do {
            $code = 'WHEEL-'.$this->randomCode(6);
        } while (PromoCode::where('code', $code)->exists());

        return PromoCode::create([
            'code' => $code,
            'discount' => $prize->value,
            'is_percent' => $prize->type === GiftWheelPrize::TYPE_PERCENT,
            'expiry_date' => now()->addDays(self::CODE_VALID_DAYS),
            'usage_limit' => 1,
            'times_used' => 0,
            'active' => true,
        ]);
    }

    private function randomCode(int $length): string
    {
        $max = strlen(self::CODE_ALPHABET) - 1;

        return implode('', array_map(fn () => self::CODE_ALPHABET[random_int(0, $max)], range(1, $length)));
    }
}
