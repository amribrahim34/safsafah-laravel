<?php

namespace App\Http\Resources\Website;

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
            'facebook'  => $this->facebook,
            'instagram' => $this->instagram,
            'tiktok'    => $this->tiktok,
            'whatsapp'  => $this->whatsapp,
            'email'     => $this->email,
            'mobile'    => $this->mobile,
            // Off only when an admin switched it off; on when the column or the row is missing.
            'gift_wheel_enabled' => (bool) ($this->gift_wheel_enabled ?? true),
        ];
    }
}
