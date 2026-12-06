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

    public function getAllProductsPaginated($search = null, $category_id = null, $brand_id = null)
    {
        return Product::query()
            ->search($search)
            ->when($category_id, fn($q) => $q->whereHas('categories', fn($q) => $q->where('categories.id', $category_id)))
            ->when($brand_id, fn($q) => $q->where('brand_id', $brand_id))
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

        return $product->load(['categories', 'brand', 'activeIngredients', 'skinTypes', 'skinConcerns', 'media']);
    }

    public function updateProduct($id, $data)
    {
        $uploadedImage = ($data['image'] ?? null) instanceof UploadedFile ? $data['image'] : null;
        unset($data['image']);

        if (isset($data['name_ar'])) {
            $data['slug_ar'] = unique_arabic_slug('products', $data['name_ar'], (int) $id);
        }
        if (isset($data['name_en'])) {
            $data['slug_en'] = unique_slug('products', $data['name_en'], (int) $id, 'slug_en');
        }

        $product = DB::transaction(function () use ($id, $data, $uploadedImage): Product {
            $product = Product::findOrFail($id);

            $product->update($data);

            $this->syncRelations($product, $data);

            if ($uploadedImage !== null) {
                Log::info('Updating product image for product ID: ' . $id, ['method' => __METHOD__]);
                $this->productMediaService->setPrimaryImageFromUploadedFile($product, $uploadedImage);
            }

            return $product->fresh();
        });

        SeoLandingCache::bump();

        return $product->load(['categories', 'brand', 'activeIngredients', 'skinTypes', 'skinConcerns', 'media']);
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
