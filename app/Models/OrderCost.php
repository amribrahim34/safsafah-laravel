<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderCost extends Model
{
    protected $fillable = [
        'order_id', 'order_item_id', 'product_id', 'quantity', 'total_cost', 'source', 'journal_entry_id', 'reversed_at',
    ];

    protected $casts = [
        'quantity'    => 'integer',
        'total_cost'  => 'integer',
        'reversed_at' => 'datetime',
    ];

    public function scopeActive($query)
    {
        return $query->whereNull('reversed_at');
    }
}
