<?php

namespace App\Services\Website;

use App\Models\Brand;
use App\Models\Product;
use App\Services\Slug\SlugRedirectService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

class BrandService
{
    /**
     * Return all active brands with their product counts. Inactive brands keep their own page
     * (see getBySlug) but are not listed.
     */
    public function getAllBrands(): Collection
    {
        return Brand::query()
            ->active()
            ->withCount('products')
            ->orderBy('id')
            ->get();
    }

    /**
     * Load a brand by slug along with its paginated products.
     */
    public function getBySlug(string $slug, int $perPage = 12): array
    {
        $brand = Brand::query()->withCount('products')->where('slug', $slug)->first();

        if (! $brand && ($id = app(SlugRedirectService::class)->resolveId('brands', $slug))) {
            $brand = Brand::query()->withCount('products')->find($id);
        }

        if (! $brand) {
            throw (new ModelNotFoundException())->setModel(Brand::class, [$slug]);
        }

        $products = Product::query()
            ->where('brand_id', $brand->id)
            ->with(ProductService::catalogRelations())
            ->inStockFirst()
            ->orderBy('products.id')
            ->paginate($perPage);

        return [
            'brand' => $brand,
            'products' => $products,
        ];
    }
}
