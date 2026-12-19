<?php

namespace App\Services\Website;

use App\Models\Product;
use App\Services\Slug\SlugRedirectService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ProductService
{
    /**
     * Eager-load all relations required by Website\ProductResource without N+1 queries.
     */
    public static function catalogRelations(): array
    {
        return [
            'brand' => fn ($q) => $q->withCount('products'),
            'categories' => fn ($q) => $q->withCount('products'),
            'skinTypes',
            'activeIngredients' => fn ($q) => $q->withCount('products'),
            'skinConcerns' => fn ($q) => $q->withCount('products'),
            'media',
        ];
    }

    /**
     * Create a new class instance.
     */
    public function getProducts(array $filters = [])
    {
        $query = Product::query()->with(static::catalogRelations());

        if (isset($filters['categoryIds'])) {
            $query->whereHas('categories', fn($q) => $q->whereIn('categories.id', $filters['categoryIds']));
        }

        if (isset($filters['productType']) && \App\Support\CareTarget::columnsReady()) {
            $query->where('product_type', $filters['productType']);
        }

        if (isset($filters['brandIds'])) {
            $query->whereIn('brand_id', $filters['brandIds']);
        }

        if (isset($filters['skinTypeIds'])) {
            $query->whereHas('skinTypes', function ($q) use ($filters) {
                $q->whereIn('skin_types.id', $filters['skinTypeIds']);
            });
        }

        if (isset($filters['skinConcernIds'])) {
            $query->whereHas('skinConcerns', function ($q) use ($filters) {
                $q->whereIn('skin_concerns.id', $filters['skinConcernIds']);
            });
        }

        if (isset($filters['activeIngredientIds'])) {
            $query->whereHas('activeIngredients', function ($q) use ($filters) {
                $q->whereIn('active_ingredients.id', $filters['activeIngredientIds']);
            });
        }

        if (isset($filters['minPrice'])) {
            $query->where('price', '>=', $filters['minPrice']);
        }

        if (isset($filters['maxPrice'])) {
            $query->where('price', '<=', $filters['maxPrice']);
        }

        if (isset($filters['searchQuery'])) {
            $ids = Product::search($filters['searchQuery'])->keys();
            $query->whereIn('id', $ids);
        }

        if (!empty($filters['recommended'])) {
            $this->applyRecommendedFilter($query, $filters['productType'] ?? null);
        }

        if (!empty($filters['sale'])) {
            $query->onSale();
        }

        // Final ordering after every filter: most recently updated first, so freshly
        // added/refreshed products (live at the supplier) lead instead of the oldest ones.
        // `id` is the tiebreaker so pagination stays stable when timestamps are equal.
        $query->orderByDesc('products.updated_at')->orderByDesc('products.id');

        $perPage = $filters['limit'] ?? 12;

        $data = $query->paginate($perPage);
        return $data;
    }

    private function applyRecommendedFilter($query, ?string $productType = null): void
    {
        $user = auth('sanctum')->user();

        if (!$user) {
            return;
        }

        $user->loadMissing([
            'beautyProfile.preferredIngredients',
            'beautyProfile.avoidedIngredients',
        ]);

        $beautyProfile = $user->beautyProfile;

        if (!$beautyProfile) {
            return;
        }

        $preferredIngredientIds = $beautyProfile->preferredIngredients->pluck('id')->toArray();
        $avoidedIngredientIds   = $beautyProfile->avoidedIngredients->pluck('id')->toArray();

        if (!empty($avoidedIngredientIds)) {
            $query->whereDoesntHave('activeIngredients', fn($q) =>
                $q->whereIn('active_ingredients.id', $avoidedIngredientIds)
            );
        }

        // Hair products are matched on the saved hair type, everything else on the skin type.
        $typeId = $productType === 'hair' ? $beautyProfile->hair_type_id : $beautyProfile->skin_type_id;

        $query->where(function ($q) use ($typeId, $preferredIngredientIds) {
            $q->whereHas('skinTypes', fn($sq) =>
                $sq->where('skin_types.id', $typeId)
            );
            if (!empty($preferredIngredientIds)) {
                $q->orWhereHas('activeIngredients', fn($sq) =>
                    $sq->whereIn('active_ingredients.id', $preferredIngredientIds)
                );
            }
        });
    }

    public function getProduct($selector)
    {
        $selector = (string) $selector;

        // Only a pure number may match an id: MySQL would otherwise cast "1004-some-slug" to 1004.
        $product = Product::with(static::catalogRelations())
            ->where(function ($q) use ($selector) {
                $q->where('slug_ar', $selector)->orWhere('slug_en', $selector);

                if (ctype_digit($selector)) {
                    $q->orWhere('id', (int) $selector);
                }
            })
            ->first();

        // A retired slug resolves to the product's CURRENT one (the caller redirects once).
        if (! $product && ($id = app(SlugRedirectService::class)->resolveId('products', $selector))) {
            $product = Product::with(static::catalogRelations())->find($id);
        }

        if (! $product) {
            throw (new ModelNotFoundException())->setModel(Product::class, [$selector]);
        }

        return $product;
    }
}
