<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GiftWheelSpinResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'mobile' => $this->mobile,
            'user_id' => $this->user_id,
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'gift_wheel_prize_id' => $this->gift_wheel_prize_id,
            'prize_label_ar' => $this->prize_label_ar,
            'prize_label_en' => $this->prize_label_en,
            'prize_type' => $this->prize_type,
            'prize_value' => $this->prize_value,
            'promo_code_id' => $this->promo_code_id,
            'code' => $this->code,
            'code_used' => $this->whenLoaded('promoCode', fn () => (int) ($this->promoCode?->times_used ?? 0) > 0),
            'expires_at' => $this->expires_at,
            'ip' => $this->ip,
            'user_agent' => $this->user_agent,
            'created_at' => $this->created_at,
        ];
    }
}
