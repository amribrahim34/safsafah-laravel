<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'product_id',
        'type',
        'quantity',
        'total_value',
        'purchase_line_id',
        'order_id',
        'journal_entry_id',
        'memo',
        'created_by_admin_id',
    ];

    protected $casts = [
        'quantity'    => 'integer',
        'total_value' => 'integer',
    ];
}
