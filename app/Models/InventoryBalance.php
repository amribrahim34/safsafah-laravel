<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryBalance extends Model
{
    protected $fillable = ['product_id', 'product_name', 'quantity', 'total_value'];

    protected $casts = [
        'quantity'    => 'integer',
        'total_value' => 'integer',
    ];

    /** Weighted-average cost per unit in piastres. */
    public function averageCost(): int
    {
        return $this->quantity > 0 ? (int) round($this->total_value / $this->quantity) : 0;
    }
}
