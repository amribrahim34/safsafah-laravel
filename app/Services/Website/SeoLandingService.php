<?php

namespace App\Services\Website;

use App\Models\ActiveIngredient;
use App\Models\Category;
use App\Models\Product;
use App\Models\SkinConcern;
use App\Services\Cache\SeoLandingCache;
use App\Services\Slug\SlugRedirectService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class SeoLandingService
{
    private const CACHE_TTL_MINUTES = 15;

    /**
     * Return all active ingredients for the storefront index.
     */
    public function getActiveIngredients(): Collection
    {
        return $this->getCachedList(ActiveIngredient::class, 'active_ingredients');
    }

    /**
     * Return all active skin concerns for the storefront index.
     */
    public function getSkinConcerns(): Collection
    {
        return $this->getCachedList(SkinConcern::class, 'skin_concerns');
    }

    /**
     * Load an active ingredient landing page by slug_en or slug_ar with hydrated cards and paginated products.
     */
    public function getActiveIngredientBySlug(string $slug, array $filters = []): array
    {
        return $this->getLandingPageBySlug(ActiveIngredient::class, 'active_ingredients', $slug, $filters);
    }

    /**
     * Load a skin concern landing page by slug_en or slug_ar with hydrated cards and paginated products.
     */
    public function getSkinConcernBySlug(string $slug, array $filters = []): array
    {
        return $this->getLandingPageBySlug(SkinConcern::class, 'skin_concerns', $slug, $filters);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function getCachedList(string $modelClass, string $cachePrefix): Collection
    {
        $version = SeoLandingCache::version();
        $cacheKey = "seo_landing:v{$version}:{$cachePrefix}:index";

        return Cache::remember($cacheKey, now()->addMinutes(self::CACHE_TTL_MINUTES), function () use ($modelClass) {
            return $modelClass::query()
                ->active()
                ->withCount('products')
                ->orderBy('id')
                ->get();
        });
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function getLandingPageBySlug(string $modelClass, string $cachePrefix, string $slug, array $filters): array
    {
        $version = SeoLandingCache::version();
        $cacheKey = "seo_landing:v{$version}:{$cachePrefix}:entity:".md5($slug);

        $entity = Cache::remember($cacheKey, now()->addMinutes(self::CACHE_TTL_MINUTES), function () use ($modelClass, $slug) {
            return $modelClass::query()
                ->active()
                ->bySlug($slug)
                ->withCount('products')
                ->first();
        });

        if (! $entity) {
            $entity = $modelClass::query()
                ->active()
                ->bySlug($slug)
                ->withCount('products')
                ->first();
        }

        if (! $entity && ($id = app(SlugRedirectService::class)->resolveId((new $modelClass)->getTable(), $slug))) {
            $entity = $modelClass::query()->active()->withCount('products')->find($id);
        }

        if (! $entity) {
            throw (new ModelNotFoundException())->setModel($modelClass, [$slug]);
        }

        $hydrated = $this->hydrateLandingRelations($entity);
        $products = $this->queryPaginatedProducts($entity, $filters);

        return [
            'entity' => $entity,
            'hydrated' => $hydrated,
            'products' => $products,
        ];
    }

    /**
     * Batch-load all referenced products and paired ingredients without N+1 queries.
     */
    private function hydrateLandingRelations(Model $entity): array
    {
        $featuredRaw = is_array($entity->featured_products) ? $entity->featured_products : [];
        $routineRaw = is_array($entity->routine_steps) ? $entity->routine_steps : [];
        $pairsWellRaw = is_array($entity->pairs_well_with) ? $entity->pairs_well_with : [];
        $avoidMixingRaw = is_array($entity->avoid_mixing_with) ? $entity->avoid_mixing_with : [];

        $productIds = collect($featuredRaw)
            ->pluck('product_id')
            ->merge(collect($routineRaw)->pluck('product_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $productsById = $productIds->isEmpty()
            ? collect()
            : Product::query()
                ->whereIn('id', $productIds)
                ->with(ProductService::catalogRelations())
                ->get()
                ->keyBy('id');

        $ingredientIds = collect($pairsWellRaw)
            ->pluck('ingredient_id')
            ->merge(collect($avoidMixingRaw)->pluck('ingredient_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $ingredientsById = $ingredientIds->isEmpty()
            ? collect()
            : ActiveIngredient::query()
                ->whereIn('id', $ingredientIds)
                ->withCount('products')
                ->get()
                ->keyBy('id');

        $featuredProducts = collect($featuredRaw)
            ->map(function (array $item) use ($productsById): ?array {
                $product = $productsById->get((int) ($item['product_id'] ?? 0));
                if (! $product) {
                    return null;
                }

                return [
                    'badge_en' => $item['badge_en'] ?? '',
                    'badge_ar' => $item['badge_ar'] ?? '',
                    'product' => $product,
                ];
            })
            ->filter()
            ->values()
            ->all();

        $routineSteps = collect($routineRaw)
            ->sortBy(fn (array $item) => (int) ($item['step_number'] ?? 0))
            ->map(function (array $item) use ($productsById): ?array {
                $product = $productsById->get((int) ($item['product_id'] ?? 0));
                if (! $product) {
                    return null;
                }

                return [
                    'step_number' => (int) ($item['step_number'] ?? 0),
                    'step_label_en' => $item['step_label_en'] ?? '',
                    'step_label_ar' => $item['step_label_ar'] ?? '',
                    'product' => $product,
                ];
            })
            ->filter()
            ->values()
            ->all();

        $pairsWellWith = collect($pairsWellRaw)
            ->map(function (array $item) use ($ingredientsById): ?array {
                $ingredient = $ingredientsById->get((int) ($item['ingredient_id'] ?? 0));
                if (! $ingredient) {
                    return null;
                }

                return [
                    'ingredient_id' => $ingredient->id,
                    'reason_en' => $item['reason_en'] ?? '',
                    'reason_ar' => $item['reason_ar'] ?? '',
                    'ingredient' => $ingredient,
                ];
            })
            ->filter()
            ->values()
            ->all();

        $avoidMixingWith = collect($avoidMixingRaw)
            ->map(function (array $item) use ($ingredientsById): array {
                $ingredientId = isset($item['ingredient_id']) ? (int) $item['ingredient_id'] : null;
                $ingredient = $ingredientId ? $ingredientsById->get($ingredientId) : null;

                return [
                    'ingredient_id' => $ingredient?->id ?? $ingredientId,
                    'name_en' => $item['name_en'] ?? $ingredient?->name_en ?? '',
                    'name_ar' => $item['name_ar'] ?? $ingredient?->name_ar ?? '',
                    'reason_en' => $item['reason_en'] ?? '',
                    'reason_ar' => $item['reason_ar'] ?? '',
                    'ingredient' => $ingredient,
                ];
            })
            ->values()
            ->all();

        return [
            'featured_products' => $featuredProducts,
            'routine_steps' => $routineSteps,
            'pairs_well_with' => $pairsWellWith,
            'avoid_mixing_with' => $avoidMixingWith,
        ];
    }

    /**
     * Query paginated products attached to the entity with optional storefront filters and sorting.
     */
    private function queryPaginatedProducts(Model $entity, array $filters)
    {
        $query = $entity->products()->with(ProductService::catalogRelations());

        if (! empty($filters['category'])) {
            $this->applyCategoryFilter($query, (string) $filters['category']);
        }

        if (! empty($filters['skin_type'])) {
            $this->applySkinTypeFilter($query, (string) $filters['skin_type']);
        }

        if (isset($filters['min_price'])) {
            $query->where('products.price', '>=', (float) $filters['min_price']);
        }

        if (isset($filters['max_price'])) {
            $query->where('products.price', '<=', (float) $filters['max_price']);
        }

        $this->applySort($query, $filters['sort'] ?? null);

        $limit = (int) ($filters['limit'] ?? 12);

        return $query->paginate($limit);
    }

    private function applyCategoryFilter(Builder|BelongsToMany $query, string $categorySelector): void
    {
        $category = ctype_digit($categorySelector)
            ? Category::find((int) $categorySelector)
            : Category::where('slug', $categorySelector)->first();

        if (! $category) {
            $query->whereRaw('1 = 0');

            return;
        }

        $categoryIds = $this->collectCategorySubtreeIds($category->id);
        $query->whereHas('categories', fn (Builder $q) => $q->whereIn('categories.id', $categoryIds));
    }

    private function collectCategorySubtreeIds(int $rootId): array
    {
        $grouped = Category::select('id', 'parent_id')->get()->groupBy('parent_id');
        $ids = [];
        $queue = [$rootId];

        while ($queue !== []) {
            $current = array_shift($queue);
            if (in_array($current, $ids, true)) {
                continue;
            }
            $ids[] = $current;

            foreach ($grouped->get($current, collect()) as $child) {
                $queue[] = $child->id;
            }
        }

        return $ids;
    }

    private function applySkinTypeFilter(Builder|BelongsToMany $query, string $skinTypeSelector): void
    {
        $query->whereHas('skinTypes', function (Builder $q) use ($skinTypeSelector): void {
            if (ctype_digit($skinTypeSelector)) {
                $q->where('skin_types.id', (int) $skinTypeSelector);

                return;
            }

            $q->where(function (Builder $sub) use ($skinTypeSelector): void {
                $sub->whereRaw('LOWER(skin_types.name_en) = ?', [mb_strtolower($skinTypeSelector, 'UTF-8')])
                    ->orWhereRaw('LOWER(skin_types.name_ar) = ?', [mb_strtolower($skinTypeSelector, 'UTF-8')]);
            });
        });
    }

    private function applySort(Builder|BelongsToMany $query, ?string $sort): void
    {
        $now = now()->toDateTimeString();
        $effectivePriceSql = '(CASE WHEN products.discount IS NOT NULL AND products.discount_starts_at IS NOT NULL AND products.discount_ends_at IS NOT NULL AND products.discount_starts_at <= ? AND products.discount_ends_at >= ? THEN products.price - products.discount ELSE products.price END)';

        // Ahead of the chosen sort, so a cheap or well rated sold-out product never leads.
        $query->orderByDesc('products.is_available');

        match ($sort) {
            'price_asc' => $query->orderByRaw("{$effectivePriceSql} ASC", [$now, $now])->orderByDesc('products.id'),
            'price_desc' => $query->orderByRaw("{$effectivePriceSql} DESC", [$now, $now])->orderByDesc('products.id'),
            'rating' => $query->withAvg('reviews', 'rating')->orderByDesc('reviews_avg_rating')->orderByDesc('products.id'),
            default => $query->orderByDesc('products.created_at')->orderByDesc('products.id'),
        };
    }
}
