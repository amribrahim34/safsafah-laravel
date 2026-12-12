<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GiftWheelPrize extends Model
{
    use HasFactory;

    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    public const TYPE_NONE = 'none';

    /**
     * Prize types the promo-code system can honour. Free shipping is left out on purpose:
     * a promo code only takes money off the subtotal, it cannot waive the shipping fee.
     */
    public const TYPES = [self::TYPE_PERCENT, self::TYPE_FIXED, self::TYPE_NONE];

    protected $fillable = [
        'label_ar',
        'label_en',
        'type',
        'value',
        'weight',
        'color',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'value' => 'float',
        'weight' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function spins(): HasMany
    {
        return $this->hasMany(GiftWheelSpin::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** The order slices are drawn in, clockwise from the top. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function isWinning(): bool
    {
        return $this->type !== self::TYPE_NONE && (float) $this->value > 0;
    }
}
