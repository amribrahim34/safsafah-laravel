<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GiftWheelSpin extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'email',
        'mobile',
        'gift_wheel_prize_id',
        'prize_label_ar',
        'prize_label_en',
        'prize_type',
        'prize_value',
        'promo_code_id',
        'code',
        'expires_at',
        'expiry_reminder_sent_at',
        'ip',
        'user_agent',
    ];

    protected $casts = [
        'prize_value' => 'float',
        'expires_at' => 'datetime',
        'expiry_reminder_sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prize(): BelongsTo
    {
        return $this->belongsTo(GiftWheelPrize::class, 'gift_wheel_prize_id');
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }
}
