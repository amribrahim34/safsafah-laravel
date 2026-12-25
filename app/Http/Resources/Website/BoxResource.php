<?php

namespace App\Http\Resources\Website;

use App\Models\Box;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A box as shoppers see it. Needs brand, skinType and items.product loaded.
 * Supplier costs and what the packaging costs the shop are never part of it.
 *
 * @mixin Box
 */
class BoxResource extends JsonResource
{
    private float $defaultPackaging = 0;

    public function withPackaging(float $default): static
    {
        $this->defaultPackaging = $default;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $productsTotal = $this->resource->productsTotal();
        $packaging = $this->resource->packagingPrice($this->defaultPackaging);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'nameAr' => $this->name_ar,
            'nameEn' => $this->name_en,
            'descriptionAr' => $this->description_ar,
            'descriptionEn' => $this->description_en,
            'brand' => $this->brand ? ['id' => $this->brand->id, 'nameAr' => $this->brand->name_ar, 'nameEn' => $this->brand->name_en, 'logo' => $this->brand->logo_url] : null,
            'skinType' => $this->skinType ? ['id' => $this->skinType->id, 'nameAr' => $this->skinType->name_ar, 'nameEn' => $this->skinType->name_en] : null,
            'image' => $this->image_url,
            'productsTotal' => $productsTotal,
            'packagingPrice' => $packaging,
            'price' => round($productsTotal + $packaging, 2),
            'available' => $this->is_active && $this->resource->isAvailable(),
            'updatedAt' => $this->updated_at,
            'items' => $this->items
                ->filter(fn ($item) => $item->product !== null)
                ->map(fn ($item) => [
                    'quantity' => $item->quantity,
                    'product' => [
                        'id' => $item->product->id,
                        'sku' => $item->product->sku,
                        'nameAr' => $item->product->name_ar,
                        'nameEn' => $item->product->name_en,
                        'slugAr' => $item->product->slug_ar,
                        'slugEn' => $item->product->slug_en,
                        'price' => (float) $item->product->price,
                        'finalPrice' => $item->product->final_price,
                        'image' => $item->product->image_url,
                        'isAvailable' => (bool) $item->product->is_available,
                    ],
                ])
                ->values()
                ->all(),
        ];
    }
}
