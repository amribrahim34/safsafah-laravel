<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone waiting to hear that an unavailable product is back. */
class StockAlert extends Model
{
    protected $fillable = [
        'product_id', 'user_id', 'email', 'mobile', 'device_token', 'locale', 'notified_at', 'contacted_at',
    ];

    protected $casts = [
        'notified_at' => 'datetime',
        'contacted_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Not told yet, by the system or by hand. */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereNull('notified_at')->whereNull('contacted_at');
    }

    public function status(): string
    {
        return $this->contacted_at ? 'contacted' : ($this->notified_at ? 'notified' : 'waiting');
    }
}
