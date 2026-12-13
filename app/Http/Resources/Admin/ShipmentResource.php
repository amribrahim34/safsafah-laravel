<?php

namespace App\Http\Resources\Admin;

use App\Services\Shipping\ShipmentTracker;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShipmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'status' => $this->status->value,
            'tracking_number' => $this->tracking_number,
            'tracking_url' => app(ShipmentTracker::class)->trackingUrl($this->resource),
            'label_url' => $this->label_url,
            'cost' => $this->cost,
            'cost_currency' => $this->cost_currency,
            'cod_amount' => $this->cod_amount,
            'weight' => $this->weight,
            'pieces' => $this->pieces,
            'city' => $this->city,
            'address' => $this->address,
            'phone' => $this->phone,
            'events' => $this->events ?? [],
            'tracked_at' => $this->tracked_at,
            'created_at' => $this->created_at,
        ];
    }
}
