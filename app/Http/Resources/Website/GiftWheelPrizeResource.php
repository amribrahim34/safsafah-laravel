<?php

namespace App\Http\Resources\Website;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A wheel slice as the shop shows it. Weights stay on the server. */
class GiftWheelPrizeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => app()->getLocale() === 'ar' ? $this->label_ar : $this->label_en,
            'label_ar' => $this->label_ar,
            'label_en' => $this->label_en,
            'color' => $this->color,
        ];
    }
}
