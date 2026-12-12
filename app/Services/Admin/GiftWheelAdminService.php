<?php

namespace App\Services\Admin;

use App\Models\GiftWheelSpin;
use Illuminate\Database\Eloquent\Builder;

class GiftWheelAdminService
{
    /** Spins matching the admin filters, newest first. */
    public function spinsQuery(array $filters): Builder
    {
        return GiftWheelSpin::query()
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', \Carbon\Carbon::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', \Carbon\Carbon::parse($to)->endOfDay()))
            ->when($filters['prize_id'] ?? null, fn ($q, $id) => $q->where('gift_wheel_prize_id', $id))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(function ($q) use ($search) {
                $q->where('email', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            }))
            ->when(array_key_exists('won', $filters) && $filters['won'] !== null, function ($q) use ($filters) {
                filter_var($filters['won'], FILTER_VALIDATE_BOOLEAN) ? $q->whereNotNull('code') : $q->whereNull('code');
            })
            ->latest('id');
    }

    /** Headline numbers for the filtered spins. */
    public function totals(array $filters): array
    {
        $base = fn () => $this->spinsQuery($filters)->reorder();

        return [
            'spins' => $base()->count(),
            'wins' => $base()->whereNotNull('code')->count(),
            'codes_used' => $base()->whereHas('promoCode', fn ($q) => $q->where('times_used', '>', 0))->count(),
            'unique_emails' => $base()->distinct()->count('email'),
        ];
    }
}
