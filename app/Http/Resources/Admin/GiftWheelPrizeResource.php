<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GiftWheelPrizeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label_ar' => $this->label_ar,
            'label_en' => $this->label_en,
            'type' => $this->type,
            'value' => $this->value,
            'weight' => $this->weight,
            'color' => $this->color,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'spins_count' => $this->whenCounted('spins'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
