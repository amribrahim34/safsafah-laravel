<?php

namespace App\Http\Resources\Website;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SkinConcernResource extends JsonResource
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
            'target' => $this->target ?? 'skin',
            'slugAr' => $this->slug_ar,
            'slugEn' => $this->slug_en,
            'productsCount' => (int) ($this->products_count ?? $this->products()->count()),
            'isIndexable' => $this->is_indexable,
            'updated_at' => $this->updated_at,
        ];
    }
}
