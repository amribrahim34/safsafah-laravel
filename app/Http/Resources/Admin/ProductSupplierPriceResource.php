<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductSupplierPriceResource extends JsonResource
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
            'product_id' => $this->product_id,
            'supplier_id' => $this->supplier_id,
            'price' => $this->price,
            'is_available' => $this->is_available,
            'last_checked_at' => $this->last_checked_at,
            'supplier' => new SupplierResource($this->whenLoaded('supplier')),
        ];
    }
}
