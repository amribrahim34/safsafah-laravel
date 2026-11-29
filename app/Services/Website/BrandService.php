<?php

namespace App\Services\Website;

use App\Models\Brand;
use App\Models\Product;
use Illuminate\Support\Collection;

class BrandService
{
    /**
     * Return all brands with their product counts.
     */
    public function getAllBrands(): Collection
    {
        return Brand::query()
            ->withCount('products')
            ->orderBy('id')
            ->get();
    }

    /**
     * Load a brand by slug along with its paginated products.
     */
    public function getBySlug(string $slug, int $perPage = 12): array
    {
        $brand = Brand::query()
            ->withCount('products')
            ->where('slug', $slug)
            ->firstOrFail();

        $products = Product::query()
            ->where('brand_id', $brand->id)
            ->with(ProductService::catalogRelations())
            ->paginate($perPage);

        return [
            'brand' => $brand,
            'products' => $products,
        ];
    }
}
