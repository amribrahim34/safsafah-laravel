<?php

namespace App\Http\Resources\Website;

use App\Services\Shipping\ShipmentTracker;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** What a customer may see: never the shop's cost or the label. */
class ShipmentTrackingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'provider' => ucfirst($this->provider),
            'status' => $this->status->value,
            'trackingNumber' => $this->tracking_number,
            'trackingUrl' => app(ShipmentTracker::class)->trackingUrl($this->resource),
            'events' => collect($this->events ?? [])->map(fn (array $event) => [
                'description' => $event['description'],
                'location' => $event['location'],
                'at' => $event['at'],
            ])->values(),
            'updatedAt' => $this->tracked_at,
        ];
    }
}
