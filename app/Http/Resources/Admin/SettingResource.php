<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SettingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'facebook'   => $this->facebook,
            'instagram'  => $this->instagram,
            'tiktok'     => $this->tiktok,
            'whatsapp'   => $this->whatsapp,
            'email'      => $this->email,
            'mobile'     => $this->mobile,
            'gift_wheel_enabled' => (bool) ($this->gift_wheel_enabled ?? true),
            'gift_packaging_price' => (float) ($this->gift_packaging_price ?? 140),
            'gift_packaging_cost'  => (float) ($this->gift_packaging_cost ?? 100),
            'gift_prepay_details'  => $this->gift_prepay_details,
            'gift_wrapped_image'   => \App\Support\GiftPages::picture($this->gift_wrapped_image),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
