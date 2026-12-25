<?php

namespace App\Http\Resources\Website;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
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
            'userId' => $this->user_id,
            'total' => $this->total,
            'subtotal' => $this->subtotal,
            'tax' => $this->tax,
            'shipping' => $this->shipping,
            'discount' => $this->discount,
            'pointsRedeemed' => (int) $this->points_redeemed,
            'pointsDiscount' => (float) $this->points_discount,
            'status' => $this->status,
            'hasTracking' => $this->relationLoaded('shipment') && (bool) $this->shipment?->status->isBooked(),
            'createdAt' => $this->created_at,
            'updatedAt' => $this->updated_at,
            'address' => $this->address, // Assuming it's a JSON field or relation
            'items' => OrderItemResource::collection($this->items),
            // Gift boxes. Added fields only: the published app ignores what it does not know.
            'boxes' => $this->whenLoaded('boxes', fn () => $this->boxes->map->toPublicArray()->all(), []),
            'packaging' => $this->whenLoaded('boxes', fn () => round((float) $this->boxes->sum('packaging_price'), 2), 0),
        ];
    }
}
