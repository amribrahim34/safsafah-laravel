<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Box */
class BoxResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'slug' => $this->slug,
            'description_ar' => $this->description_ar,
            'description_en' => $this->description_en,
            'brand_id' => $this->brand_id,
            'brand' => $this->brand?->only(['id', 'name_ar', 'name_en']),
            'skin_type_id' => $this->skin_type_id,
            'skin_type' => $this->skinType?->only(['id', 'name_ar', 'name_en']),
            'image' => $this->image_url,
            'packaging_price' => $this->packaging_price,
            'is_active' => $this->is_active,
            'gift_name' => $this->gift_name,
            'card_color' => $this->card_color,
            'gift_group' => $this->gift_group,
            'display_steps' => array_map(
                fn (array $step) => ['label' => $step['label']] + (\App\Support\GiftPages::picture($step) ?? []),
                $this->display_steps ?? [],
            ),
            'sort_order' => $this->sort_order,
            'available' => $this->resource->isAvailable(),
            'products_total' => $this->resource->productsTotal(),
            'items' => $this->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'name_ar' => $item->product?->name_ar,
                'name_en' => $item->product?->name_en,
                'image' => $item->product?->image_url,
            ])->all(),
        ];
    }
}
