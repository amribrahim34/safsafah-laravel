<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseLine extends Model
{
    public const STOCK = 'STOCK';
    public const ORDER = 'ORDER';

    protected $fillable = [
        'purchase_id',
        'product_id',
        'product_name',
        'quantity',
        'unit_cost',
        'line_total',
        'allocation',
        'order_id',
        'consumed_at',
    ];

    protected $casts = [
        'quantity'    => 'integer',
        'unit_cost'   => 'integer',
        'line_total'  => 'integer',
        'consumed_at' => 'datetime',
    ];

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
