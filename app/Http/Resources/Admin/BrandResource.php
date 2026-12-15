<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BrandResource extends JsonResource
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
            'slug' => $this->slug,
            'description_ar' => $this->description_ar,
            'description_en' => $this->description_en,
            'meta_title_ar' => $this->meta_title_ar,
            'meta_title_en' => $this->meta_title_en,
            'meta_description_ar' => $this->meta_description_ar,
            'meta_description_en' => $this->meta_description_en,
            'logo_url' => $this->logo_url ,
            'is_active' => (bool) $this->is_active,
            'is_indexable' => (bool) $this->is_indexable,
            'products_count' => $this->whenCounted('products'),
            // Only the brands list counts these; products with at least one supplier price.
            'products_with_suppliers_count' => $this->when(
                array_key_exists('products_with_suppliers_count', $this->resource->getAttributes()),
                fn () => (int) $this->products_with_suppliers_count,
            ),
            'suppliers_coverage_percent' => $this->when(
                array_key_exists('products_with_suppliers_count', $this->resource->getAttributes())
                    && array_key_exists('products_count', $this->resource->getAttributes()),
                fn () => $this->products_count > 0
                    ? round($this->products_with_suppliers_count / $this->products_count * 100, 1)
                    : 0,
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
