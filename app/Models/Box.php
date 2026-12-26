<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A ready gift box: one brand's products for one skin type. */
class Box extends Model
{
    use HasFactory;

    protected $fillable = [
        'name_ar', 'name_en', 'slug', 'description_ar', 'description_en',
        'brand_id', 'skin_type_id', 'image', 'packaging_price', 'is_active', 'sort_order',
        'gift_name', 'card_color', 'gift_group', 'display_steps',
    ];

    protected $casts = [
        'packaging_price' => 'float',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'display_steps' => 'array',
    ];

    public function items()
    {
        return $this->hasMany(BoxItem::class)->orderBy('id');
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function skinType()
    {
        return $this->belongsTo(SkinType::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /** What the packaging of this box costs the customer. */
    public function packagingPrice(float $default): float
    {
        return $this->packaging_price ?? $default;
    }

    /** What the products cost today, sales included. Needs items.product loaded. */
    public function productsTotal(): float
    {
        return round($this->items->sum(fn (BoxItem $i) => ($i->product?->final_price ?? 0) * $i->quantity), 2);
    }

    /** Any product missing or sold out makes the whole box unavailable. */
    public function isAvailable(): bool
    {
        return $this->items->isNotEmpty()
            && $this->items->every(fn (BoxItem $i) => $i->product !== null && $i->product->is_available);
    }

    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        return preg_match('#^https?://#i', $this->image) === 1 ? $this->image : asset('storage/'.ltrim($this->image, '/'));
    }
}
