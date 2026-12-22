<?php

namespace App\Services\Admin;

use App\Models\Product;
use App\Services\Cache\SeoLandingCache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProductService
{
    public function __construct(private ProductMediaService $productMediaService)
    {
    }

    public function getAllProductsPaginated(
        $search = null,
        $category_id = null,
        $brand_id = null,
        ?bool $is_available = null,
        bool $no_gtin = false,
        bool $no_suppliers = false,
        bool $on_sale = false,
        ?string $product_type = null,
    ) {
        return Product::query()
            ->search($search)
            ->when($category_id, fn($q) => $q->whereHas('categories', fn($q) => $q->where('categories.id', $category_id)))
            ->when($brand_id, fn($q) => $q->where('brand_id', $brand_id))
            ->when($is_available !== null, fn($q) => $q->where('is_available', $is_available))
            ->when($no_gtin, fn($q) => $q->where(fn($q) => $q->whereNull('gtin')->orWhere('gtin', '')))
            ->when($no_suppliers, fn($q) => $q->whereDoesntHave('supplierPrices'))
            ->when($on_sale, fn($q) => $q->onSale())
            ->when($product_type && \App\Support\CareTarget::columnsReady(), fn($q) => $q->where('product_type', $product_type))
            ->with(['categories', 'brand', 'activeIngredients', 'skinTypes', 'skinConcerns'])
            ->latest()
            ->paginate(30);
    }

    public function getProductById($id)
    {
        return Product::with(['categories', 'brand', 'activeIngredients', 'skinTypes', 'skinConcerns', 'media'])->findOrFail($id);
    }

    public function createProduct($data)
    {
        $uploadedImage = ($data['image'] ?? null) instanceof UploadedFile ? $data['image'] : null;
        unset($data['image']);

        $data['slug_ar'] = unique_arabic_slug('products', $data['name_ar']);
        $data['slug_en'] = unique_slug('products', $data['name_en'], null, 'slug_en');

        $product = DB::transaction(function () use ($data, $uploadedImage): Product {
            $product = Product::create($data);

            $this->syncRelations($product, $data);

            if ($uploadedImage !== null) {
                $this->productMediaService->setPrimaryImageFromUploadedFile($product, $uploadedImage);
            }

            return $product->refresh();
        });

        SeoLandingCache::bump();

        return $this->reindex($product);
    }

    public function updateProduct($id, $data)
    {
        $uploadedImage = ($data['image'] ?? null) instanceof UploadedFile ? $data['image'] : null;
        unset($data['image']);

        // A published URL is a ranking asset: editing a name must not move it. The URL is only
        // rebuilt on an explicit request (regenerate_slug) or when the product has none yet.
        $regenerateSlug = filter_var($data['regenerate_slug'] ?? false, FILTER_VALIDATE_BOOLEAN);
        unset($data['regenerate_slug']);

        $product = DB::transaction(function () use ($id, $data, $uploadedImage, $regenerateSlug): Product {
            $product = Product::findOrFail($id);

            $nameAr = $data['name_ar'] ?? $product->name_ar;
            $nameEn = $data['name_en'] ?? $product->name_en;

            if ($regenerateSlug || empty($product->slug_ar)) {
                $data['slug_ar'] = unique_arabic_slug('products', $nameAr, (int) $id);
            }
            if ($regenerateSlug || empty($product->slug_en)) {
                $data['slug_en'] = unique_slug('products', $nameEn, (int) $id, 'slug_en');
            }

            // Old slugs are saved to slug_redirects by the model, so they keep redirecting.
            $product->update($data);

            $this->syncRelations($product, $data);

            if ($uploadedImage !== null) {
                Log::info('Updating product image for product ID: ' . $id, ['method' => __METHOD__]);
                $this->productMediaService->setPrimaryImageFromUploadedFile($product, $uploadedImage);
            }

            return $product->fresh();
        });

        SeoLandingCache::bump();

        return $this->reindex($product);
    }

    public function deleteProduct($id)
    {
        $product = Product::with('media')->findOrFail($id);
        $pathsToDelete = $this->productMediaService->collectLocalPathsForProduct($product);

        $deleted = $product->delete();
        $this->productMediaService->deleteLocalFiles($pathsToDelete);
        SeoLandingCache::bump();

        return $deleted;
    }

    /**
     * Saving the product indexes it before its relations are synced, and syncing alone saves
     * nothing, so it is sent to the search index again once they are in place.
     */
    private function reindex(Product $product): Product
    {
        $product->load(['categories', 'brand', 'activeIngredients', 'skinTypes', 'skinConcerns', 'media']);
        $product->searchable();

        return $product;
    }

    private function syncRelations(Product $product, array $data)
    {
        if (isset($data['category_ids'])) {
            $product->categories()->sync($data['category_ids']);
        }
        if (isset($data['active_ingredients'])) {
            $product->activeIngredients()->sync($data['active_ingredients']);
        }
        if (isset($data['skin_types'])) {
            $product->skinTypes()->sync($data['skin_types']);
        }
        if (isset($data['skin_concerns'])) {
            $product->skinConcerns()->sync($data['skin_concerns']);
        }
    }
}
