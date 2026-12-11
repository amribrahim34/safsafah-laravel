<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductSupplierPrice extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'supplier_id',
        'price',
        'is_available',
        'last_checked_at',
    ];

    // Mirrors the column default so a freshly created model reports it before a refresh.
    protected $attributes = [
        'is_available' => true,
    ];

    protected $casts = [
        'price'           => 'float',
        'is_available'    => 'boolean',
        'last_checked_at' => 'datetime',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function scopeAvailable($query)
    {
        return $query->where('is_available', true);
    }
}
