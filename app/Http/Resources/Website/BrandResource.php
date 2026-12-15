<?php

namespace App\Http\Resources\Website;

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
            'nameAr' => $this->name_ar,
            'nameEn' => $this->name_en,
            'slug' => $this->slug,
            'descriptionAr' => $this->description_ar,
            'descriptionEn' => $this->description_en,
            'metaTitleAr' => $this->meta_title_ar,
            'metaTitleEn' => $this->meta_title_en,
            'metaDescriptionAr' => $this->meta_description_ar,
            'metaDescriptionEn' => $this->meta_description_en,
            'logo' => $this->logo_url,
            'isIndexable' => (bool) $this->is_indexable,
            'productsCount' => (int) ($this->products_count ?? $this->products()->count()),
            'updated_at' => $this->updated_at,
        ];
    }
}
