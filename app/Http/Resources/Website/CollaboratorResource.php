<?php

namespace App\Http\Resources\Website;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CollaboratorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'status'         => $this->status,
            'commissionRate' => $this->commission_rate,
            'requestedCode'  => $this->requested_code,
            'instagramUrl'   => $this->instagram_url,
            'tiktokUrl'      => $this->tiktok_url,
            'facebookUrl'    => $this->facebook_url,
            'youtubeUrl'     => $this->youtube_url,
            'payoutMethod'   => $this->payout_method,
            'payoutDetails'  => $this->payout_details,
            'approvedAt'     => $this->approved_at,
            'createdAt'      => $this->created_at,
            'promoCodes'     => $this->promoCodes->map(fn ($code) => [
                'id'         => $code->id,
                'code'       => $code->code,
                'discount'   => $code->discount,
                'isPercent'  => $code->is_percent,
                'active'     => $code->active,
                'expiryDate' => $code->expiry_date,
                'timesUsed'  => $code->times_used,
            ])->values(),
        ];
    }
}
