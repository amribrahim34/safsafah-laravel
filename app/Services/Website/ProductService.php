<?php

namespace App\Services\Website;

use App\Models\Product;
use App\Services\Slug\SlugRedirectService;
use App\Models\Category;
use App\Support\GiftSearch;
use App\Support\SearchQuery;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ProductService
{
    /** Algolia returns 20 hits unless asked; 1000 is the most it serves for one query. */
    private const MAX_SEARCH_HITS = 1000;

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

        $searchIds = null;

        if (isset($filters['searchQuery'])) {
            $searchIds = $this->searchIds($filters['searchQuery']);
            $query->whereIn('id', $searchIds);
        }

        if (!empty($filters['recommended'])) {
            $this->applyRecommendedFilter($query, $filters['productType'] ?? null);
        }

        if (!empty($filters['sale'])) {
            $query->onSale();
        }

        if (!empty($filters['inStock'])) {
            $query->where('is_available', true);
        }

        // Final ordering after every filter. Available products always come before sold-out ones.
        // Within each group a search keeps the engine's relevance order and browsing
        // shows the most recently updated first, so freshly added/refreshed products (live at the
        // supplier) lead instead of the oldest ones. `id` is the tiebreaker so pagination stays
        // stable when timestamps are equal.
        $query->inStockFirst();

        if ($searchIds) {
            $this->orderByIds($query, $searchIds);
        } else {
            $query->orderByDesc('products.updated_at')->orderByDesc('products.id');
        }

        $perPage = $filters['limit'] ?? 12;

        $data = $query->paginate($perPage);
        return $data;
    }

    /**
     * Every product the search engine matches, best match first.
     *
     * @return array<int, int>
     */
    private function searchIds(string $search): array
    {
        $query = SearchQuery::normalize($search);
        $rest = GiftSearch::rest($query);

        if ($rest !== null && ($sets = $this->setIds($rest)) !== []) {
            return $sets;
        }

        return $this->engineIds($query);
    }

    /**
     * Products for a search that asks for a box or a kit: the sets category, narrowed by whatever
     * else was typed. Empty when the store has no such category, so the normal search runs.
     *
     * @return array<int, int>
     */
    private function setIds(string $rest): array
    {
        $root = Category::query()->where('name_ar', GiftSearch::CATEGORY_NAME_AR)->first();
        if (! $root) {
            return [];
        }

        $categories = [$root->id];
        for ($level = [$root->id]; $level = Category::query()->whereIn('parent_id', $level)->pluck('id')->all();) {
            $categories = array_merge($categories, $level);
        }

        $all = Product::query()
            ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categories))
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($rest === '') {
            return $all;
        }

        $hits = $this->engineIds($rest);
        // Kits filed outside the category still count when their name says what they are.
        $namedSets = Product::query()->whereIn('id', array_diff($hits, $all))->get(['id', 'name_ar', 'name_en'])
            ->filter(fn (Product $p) => GiftSearch::namesASet((string) $p->name_ar, (string) $p->name_en))
            ->pluck('id')->all();
        $matching = array_values(array_intersect($hits, array_merge($all, $namedSets)));

        return $matching ?: $all;
    }

    /** @return array<int, int> */
    private function engineIds(string $query): array
    {
        return Product::search($query)
            // When nothing matches every word, match any of them rather than return nothing.
            ->options(['removeWordsIfNoResults' => 'allOptional'])
            ->take(self::MAX_SEARCH_HITS)
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** CASE rather than MySQL's FIELD(), which SQLite does not have. */
    private function orderByIds($query, array $ids): void
    {
        $cases = '';
        foreach (array_values($ids) as $position => $id) {
            $cases .= ' WHEN ' . (int) $id . ' THEN ' . $position;
        }

        $query->orderByRaw("CASE products.id{$cases} END");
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

    /**
     * Products a shopper may also like next to this one, best match first.
     *
     * A candidate shares at least one category, the brand, a concern or an active ingredient with
     * the product. Matches are ranked by how much they share (a category counts most), in-stock
     * products lead, and the newest catalog products fill the rest so the strip is not left short.
     * Hair, skin and body products are never mixed once the product-type column exists.
     */
    public function getSimilarProducts($selector, int $limit = 10)
    {
        $product = $this->getProduct($selector);
        $product->loadMissing(['categories', 'skinConcerns', 'activeIngredients']);

        $categoryIds = $product->categories->pluck('id')->all();
        $concernIds = $product->skinConcerns->pluck('id')->all();
        $ingredientIds = $product->activeIngredients->pluck('id')->all();

        $sameType = \App\Support\CareTarget::columnsReady() && filled($product->product_type);

        $base = fn () => Product::query()
            ->where('products.id', '!=', $product->id)
            ->when($sameType, fn ($q) => $q->where('product_type', $product->product_type));

        $candidates = $base()
            ->where(function ($q) use ($product, $categoryIds, $concernIds, $ingredientIds) {
                $q->whereRaw('1 = 0');
                if ($categoryIds) {
                    $q->orWhereHas('categories', fn ($c) => $c->whereIn('categories.id', $categoryIds));
                }
                if ($product->brand_id) {
                    $q->orWhere('brand_id', $product->brand_id);
                }
                if ($concernIds) {
                    $q->orWhereHas('skinConcerns', fn ($c) => $c->whereIn('skin_concerns.id', $concernIds));
                }
                if ($ingredientIds) {
                    $q->orWhereHas('activeIngredients', fn ($c) => $c->whereIn('active_ingredients.id', $ingredientIds));
                }
            })
            ->with(static::catalogRelations())
            ->orderByDesc('products.updated_at')
            ->orderByDesc('products.id')
            ->limit(80)
            ->get();

        $ranked = $candidates
            ->map(function (Product $candidate) use ($product, $categoryIds, $concernIds, $ingredientIds) {
                $score = 3 * count(array_intersect($categoryIds, $candidate->categories->pluck('id')->all()))
                    + 2 * count(array_intersect($concernIds, $candidate->skinConcerns->pluck('id')->all()))
                    + count(array_intersect($ingredientIds, $candidate->activeIngredients->pluck('id')->all()))
                    + ($product->brand_id && $candidate->brand_id === $product->brand_id ? 2 : 0);

                return ['product' => $candidate, 'score' => $score];
            })
            // In stock first, then the closest match; the newest wins a tie (the list is already newest first).
            ->sortBy([
                fn ($a, $b) => $b['product']->is_available <=> $a['product']->is_available,
                fn ($a, $b) => $b['score'] <=> $a['score'],
            ])
            ->pluck('product')
            ->take($limit)
            ->values();

        if ($ranked->count() < $limit) {
            $fill = $base()
                ->whereNotIn('products.id', $ranked->pluck('id'))
                ->where('is_available', true)
                ->with(static::catalogRelations())
                ->orderByDesc('products.updated_at')
                ->orderByDesc('products.id')
                ->limit($limit - $ranked->count())
                ->get();

            $ranked = $ranked->concat($fill)->values();
        }

        return $ranked;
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
