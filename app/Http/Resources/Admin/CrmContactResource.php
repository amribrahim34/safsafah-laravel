<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class CrmContactResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Set only on the list, where the figures were counted.
        $counted = array_key_exists('orders_count', $this->resource->getAttributes());

        return [
            'id' => $this->id,
            'name' => $this->name,
            'mobile' => $this->mobile,
            'channel' => $this->channel,
            'user_id' => $this->user_id,
            'last_contacted_at' => $this->last_contacted_at,
            'opted_out_at' => $this->opted_out_at,
            $this->mergeWhen($counted, fn () => [
                'orders_count' => $this->orders_count,
                'last_order_at' => $this->utc($this->last_order_at),
                'last_offer_at' => $this->utc($this->last_offer_at),
            ]),
        ];
    }

    /** An aggregate comes back as the bare database text, which a browser would read as local time. */
    private function utc(?string $value): ?string
    {
        return $value ? Carbon::parse($value, 'UTC')->toJSON() : null;
    }
}
