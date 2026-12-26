<?php

namespace App\Http\Resources\Admin;

use App\Support\GiftPages;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\GiftPage */
class GiftPageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only([
                'id', 'slug', 'is_active', 'sort_order', 'buyer_gender', 'recipient', 'nav_label', 'page_title',
                'meta_description', 'headline', 'intro', 'background', 'featured_box_id', 'featured_label',
                'card_heading', 'card_to', 'card_from', 'card_message', 'closing_heading', 'whatsapp_message',
            ]),
            'group_order' => $this->group_order ?? GiftPages::GROUPS,
            'hero_images' => array_values(array_filter(array_map(GiftPages::picture(...), $this->hero_images ?? []))),
            'orders_count' => (int) ($this->orders_count ?? 0),
            'boxes' => $this->whenLoaded('pageBoxes', fn () => $this->pageBoxes->map->only(['box_id', 'line', 'is_visible'])->all()),
            'preview_token' => $this->whenLoaded('pageBoxes', fn () => GiftPages::previewToken($this->slug)),
        ];
    }
}
