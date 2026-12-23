<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A reminder to get back to someone on a given Cairo day. */
class CrmFollowUp extends Model
{
    public const MANUAL = 'manual';
    public const CHECK_IN = 'check_in';
    public const REFILL = 'refill';

    protected $fillable = ['contact_id', 'order_id', 'product_id', 'kind', 'due_on', 'note', 'done_at'];

    protected $casts = ['done_at' => 'datetime'];

    public function contact()
    {
        return $this->belongsTo(CrmContact::class, 'contact_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('done_at');
    }
}
