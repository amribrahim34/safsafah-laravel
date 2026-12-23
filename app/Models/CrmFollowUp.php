<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A reminder to get back to someone on a given Cairo day. */
class CrmFollowUp extends Model
{
    public const MANUAL = 'manual';

    protected $fillable = ['contact_id', 'order_id', 'kind', 'due_on', 'note', 'done_at'];

    protected $casts = ['done_at' => 'datetime'];

    public function contact()
    {
        return $this->belongsTo(CrmContact::class, 'contact_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('done_at');
    }
}
