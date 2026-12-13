<?php

namespace App\Models;

use App\Enums\CollaboratorCommissionStatusEnum;
use App\Enums\CollaboratorStatusEnum;
use App\Observers\CollaboratorObserver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy(CollaboratorObserver::class)]
class Collaborator extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'status',
        'commission_rate',
        'requested_code',
        'instagram_url',
        'tiktok_url',
        'facebook_url',
        'youtube_url',
        'payout_method',
        'payout_details',
        'notes',
        'approved_at',
    ];

    // Mirrors the column defaults so a freshly created model reports them before a refresh.
    protected $attributes = [
        'status'          => CollaboratorStatusEnum::PENDING->value,
        'commission_rate' => 10,
    ];

    protected $casts = [
        'commission_rate' => 'float',
        'approved_at'     => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function promoCodes()
    {
        return $this->hasMany(PromoCode::class);
    }

    public function commissions()
    {
        return $this->hasMany(CollaboratorCommission::class);
    }

    public function payouts()
    {
        return $this->hasMany(CollaboratorPayout::class);
    }

    /**
     * Commissions narrowed the way both the dashboard and the admin list need them.
     *
     * @param  bool  $deliveredOnly  delivered orders, whether or not they have been paid yet
     * @param  string|null  $month  "YYYY-MM"; filters by the month the order was delivered
     */
    public function filteredCommissions(?string $status = null, ?string $month = null, bool $deliveredOnly = false)
    {
        $start = $month ? CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth() : null;

        return $this->commissions()
            ->when($deliveredOnly, fn ($q) => $q->whereIn('status', [
                CollaboratorCommissionStatusEnum::APPROVED->value,
                CollaboratorCommissionStatusEnum::PAID->value,
            ]))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($start, fn ($q) => $q->whereBetween('approved_at', [$start, $start->endOfMonth()]));
    }

    public function scopeActive($query)
    {
        return $query->where('status', CollaboratorStatusEnum::ACTIVE->value);
    }

    /** Approved commissions that have not been paid out yet, i.e. what we owe right now. */
    public function scopeWithBalanceOwed($query)
    {
        return $query->withSum(
            ['commissions as balance_owed' => fn ($q) => $q->where('status', CollaboratorCommissionStatusEnum::APPROVED->value)],
            'amount'
        );
    }
}
