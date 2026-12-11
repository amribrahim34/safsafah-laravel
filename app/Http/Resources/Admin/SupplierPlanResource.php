<?php

namespace App\Http\Resources\Admin;

use App\Services\Admin\Sourcing\SupplierPlan;
use App\Services\Admin\Sourcing\SupplierPlanLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property SupplierPlan $resource
 */
class SupplierPlanResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'supplier' => new SupplierResource($this->supplier),
            'required_count' => $this->requiredCount,
            'available_count' => $this->availableCount(),
            'unavailable_count' => $this->unavailableCount(),
            'available_quantity' => $this->availableQuantity(),
            'available_total' => $this->availableTotal(),
            'all_total' => $this->allTotal(),
            'is_complete' => $this->isComplete(),
            'meets_minimum_order' => $this->meetsMinimumOrder(),
            'oldest_checked_at' => $this->oldestCheckedAt(),
            'lines' => $this->lines->map(fn (SupplierPlanLine $line) => [
                'price_id' => $line->price->id,
                'product' => [
                    'id' => $line->price->product_id,
                    'name_ar' => $line->price->product?->name_ar,
                    'name_en' => $line->price->product?->name_en,
                    'sku' => $line->price->product?->sku,
                    'image_url' => $line->price->product?->image_url,
                    'price' => $line->price->product?->price,
                ],
                'quantity' => $line->quantity,
                'unit_price' => $line->price->price,
                'total' => $line->total(),
                'is_available' => $line->isAvailable(),
                'last_checked_at' => $line->price->last_checked_at,
            ])->values(),
        ];
    }
}
