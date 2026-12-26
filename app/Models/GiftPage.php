<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One gift-choosing page: the copy for one kind of buyer and the order it shows the boxes in. */
class GiftPage extends Model
{
    protected $fillable = [
        'slug', 'is_active', 'sort_order', 'buyer_gender', 'recipient', 'nav_label', 'page_title', 'meta_description',
        'headline', 'intro', 'background', 'hero_images', 'featured_box_id', 'featured_label', 'group_order',
        'card_heading', 'card_to', 'card_from', 'card_message', 'closing_heading', 'whatsapp_message',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'featured_box_id' => 'integer',
        'hero_images' => 'array',
        'group_order' => 'array',
    ];

    public function pageBoxes()
    {
        return $this->hasMany(GiftPageBox::class)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
