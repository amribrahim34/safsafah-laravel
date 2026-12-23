<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'slug_ar' => $this->slug_ar,
            'slug_en' => $this->slug_en,
            'description_ar' => $this->description_ar,
            'description_en' => $this->description_en,
            'faqs_ar' => $this->faqs_ar ?? [],
            'faqs_en' => $this->faqs_en ?? [],
            'seo_name_ar' => $this->seo_name_ar,
            'seo_name_en' => $this->seo_name_en,
            'meta_description_ar' => $this->meta_description_ar,
            'price' => $this->price,
            'discount' => $this->discount,
            'discount_starts_at' => $this->discount_starts_at,
            'discount_ends_at' => $this->discount_ends_at,
            'discount_percentage' => $this->discount_percentage,
            'final_price' => $this->final_price,
            'sku' => $this->sku,
            'refill_days' => $this->refill_days,
            'gtin' => filled($this->gtin) ? $this->gtin : null,
            'is_available' => (bool) $this->is_available,
            'categories' => CategoryResource::collection($this->whenLoaded('categories')),
            'brand_id' => $this->brand_id,
            'product_type' => $this->product_type ?? 'skin',
            'brand' => $this->whenLoaded('brand'), // Or BrandResource if exists
            'image_url' => $this->image_url, // Using the accessor for image URL
            'video_url' => filled($this->video_url) ? $this->video_url : null,
            'media' => ProductMediaResource::collection($this->whenLoaded('media')),
            'active_ingredients' => ActiveIngrediantResource::collection($this->whenLoaded('activeIngredients')),
            'skin_types' => $this->whenLoaded('skinTypes'), // Or SkinTypeResource
            'skin_concerns' => $this->whenLoaded('skinConcerns'), // Or SkinConcernResource
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
