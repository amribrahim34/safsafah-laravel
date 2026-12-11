<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CollaboratorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'user'            => $this->whenLoaded('user', fn () => [
                'id'     => $this->user->id,
                'name'   => $this->user->name,
                'email'  => $this->user->email,
                'mobile' => $this->user->mobile,
            ]),
            'status'          => $this->status,
            'commission_rate' => $this->commission_rate,
            'requested_code'  => $this->requested_code,
            'instagram_url'   => $this->instagram_url,
            'tiktok_url'      => $this->tiktok_url,
            'facebook_url'    => $this->facebook_url,
            'youtube_url'     => $this->youtube_url,
            'payout_method'   => $this->payout_method,
            'payout_details'  => $this->payout_details,
            'notes'           => $this->notes,
            'approved_at'     => $this->approved_at,
            'promo_codes_count' => $this->whenCounted('promoCodes'),
            'balance_owed'    => $this->when(
                array_key_exists('balance_owed', $this->resource->getAttributes()),
                fn () => round((float) ($this->balance_owed ?? 0), 2)
            ),
            'promo_codes'     => $this->whenLoaded('promoCodes', fn () => $this->promoCodes->map(fn ($code) => [
                'id'         => $code->id,
                'code'       => $code->code,
                'discount'   => $code->discount,
                'is_percent' => $code->is_percent,
                'active'     => $code->active,
                'times_used' => $code->times_used,
            ])->values()),
            'created_at'      => $this->created_at,
            'updated_at'      => $this->updated_at,
        ];
    }
}
