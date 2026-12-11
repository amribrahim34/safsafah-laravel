<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierResource extends JsonResource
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
            'name' => $this->name,
            'website_url' => $this->website_url,
            'facebook_url' => $this->facebook_url,
            'instagram_url' => $this->instagram_url,
            'tiktok_url' => $this->tiktok_url,
            'telegram_url' => $this->telegram_url,
            'sales_phone' => $this->sales_phone,
            'min_order_amount' => $this->min_order_amount,
            'min_order_quantity' => $this->min_order_quantity,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'product_prices_count' => $this->whenCounted('productPrices'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
