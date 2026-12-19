<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderRevenue extends Model
{
    protected $fillable = [
        'order_id', 'journal_entry_id', 'entry_date', 'sales', 'discounts', 'shipping_income', 'total', 'payment_method', 'reversed_at',
    ];

    protected $casts = [
        'entry_date'      => 'date:Y-m-d',
        'sales'           => 'integer',
        'discounts'       => 'integer',
        'shipping_income' => 'integer',
        'total'           => 'integer',
        'reversed_at'     => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeActive($query)
    {
        return $query->whereNull('reversed_at');
    }

    /** Revenue after discounts, shipping included. */
    public function netRevenue(): int
    {
        return $this->sales - $this->discounts + $this->shipping_income;
    }
}
