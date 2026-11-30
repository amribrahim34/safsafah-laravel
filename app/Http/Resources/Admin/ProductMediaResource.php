<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductMediaResource extends JsonResource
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
            'type' => $this->type,
            'url' => $this->url,
            'thumbnail_url' => $this->thumbnail_url,
            'alt_ar' => $this->alt_ar,
            'alt_en' => $this->alt_en,
            'sort_order' => $this->sort_order,
            'is_primary' => (bool) $this->is_primary,
            'mime' => $this->mime,
            'size_bytes' => $this->size_bytes,
        ];
    }
}
