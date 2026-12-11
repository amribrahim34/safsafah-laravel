<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps the array built by SupplierSourcingService::getPendingOrdersSourcing().
 */
class PendingOrdersSourcingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'statuses' => $this->resource['statuses'],
            'orders_count' => $this->resource['orders_count'],
            'products_count' => $this->resource['products_count'],
            'total_quantity' => $this->resource['total_quantity'],
            'suppliers' => SupplierPlanResource::collection($this->resource['plans']),
            'unsourced_products' => $this->resource['unsourced']->map(fn (array $row) => [
                'product' => [
                    'id' => $row['product']->id,
                    'name_ar' => $row['product']->name_ar,
                    'name_en' => $row['product']->name_en,
                    'sku' => $row['product']->sku,
                    'image_url' => $row['product']->image_url,
                    'price' => $row['product']->price,
                ],
                'quantity' => $row['quantity'],
                'orders_count' => $row['orders_count'],
                'carrying_suppliers_count' => $row['carrying_suppliers_count'],
            ])->values(),
        ];
    }
}
