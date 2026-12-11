<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'website_url',
        'facebook_url',
        'instagram_url',
        'tiktok_url',
        'telegram_url',
        'sales_phone',
        'min_order_amount',
        'min_order_quantity',
        'notes',
        'is_active',
    ];

    // Mirrors the column default so a freshly created model reports it before a refresh.
    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'min_order_amount'   => 'float',
        'min_order_quantity' => 'integer',
        'is_active'          => 'boolean',
    ];

    public function productPrices()
    {
        return $this->hasMany(ProductSupplierPrice::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch($query, $search)
    {
        return $query->when($search, function ($q) use ($search) {
            $q->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('sales_phone', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%");
            });
        });
    }
}
