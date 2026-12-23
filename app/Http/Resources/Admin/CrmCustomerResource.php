<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;

/** A contact with everything known about them. */
class CrmCustomerResource extends CrmContactResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'orders' => $this->orders->map->only(['id', 'status', 'total', 'created_at'])->all(),
            'activities' => $this->activities->map(fn ($activity) => [
                ...$activity->only(['id', 'type', 'outcome', 'body', 'order_id', 'created_at']),
                'promo_code' => $activity->promoCode?->code,
            ])->all(),
            'follow_ups' => CrmFollowUpResource::collection($this->followUps)->resolve($request),
        ];
    }
}
