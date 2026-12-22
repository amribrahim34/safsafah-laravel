<?php

namespace App\Services\Admin\Concerns;

use App\Models\Product;
use App\Services\Cache\SeoLandingCache;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

trait ManagesSeoLandingResource
{
    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function getPaginatedResources(
        string $modelClass,
        ?string $search = null,
        ?bool $isActive = null,
        int $perPage = 10
    ): LengthAwarePaginator {
        return $modelClass::query()
            ->withCount('products')
            ->search($search)
            ->when($isActive !== null, fn ($q) => $q->where('is_active', $isActive))
            ->paginate($perPage);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function getResourcesForSelect(string $modelClass): Collection
    {
        return $modelClass::query()
            ->withCount('products')
            ->get();
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function findResourceById(string $modelClass, int|string $id): Model
    {
        return $modelClass::query()
            ->withCount('products')
            ->with($this->linkedProducts())
            ->findOrFail($id);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function createLandingResource(string $modelClass, array $data): Model
    {
        $hasProductIds = array_key_exists('product_ids', $data);
        $productIds = $data['product_ids'] ?? [];
        unset($data['product_ids']);

        $data['is_active'] = $data['is_active'] ?? true;

        $table = (new $modelClass())->getTable();

        if (empty($data['slug_en'])) {
            $data['slug_en'] = $this->generateUniqueSlugEn(
                $table,
                $data['name_en'] ?? null,
                $data['name_ar'] ?? null
            );
        }

        if (empty($data['slug_ar'])) {
            $data['slug_ar'] = $this->generateUniqueSlugAr(
                $table,
                $data['name_ar'] ?? null,
                $data['name_en'] ?? null
            );
        }

        $relinked = [];

        $record = DB::transaction(function () use ($modelClass, $data, $hasProductIds, $productIds, &$relinked): Model {
            $record = $modelClass::create($data);

            if ($hasProductIds) {
                $relinked = $record->products()->sync($productIds ?? []);
            }

            return $record;
        });

        $this->reindexRelinked($relinked);

        SeoLandingCache::bump();

        return $record->loadCount('products')->load($this->linkedProducts());
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function updateLandingResource(string $modelClass, int|string $id, array $data): Model
    {
        $record = $modelClass::findOrFail($id);

        $hasProductIds = array_key_exists('product_ids', $data);
        $productIds = $data['product_ids'] ?? [];
        unset($data['product_ids']);

        if (array_key_exists('is_active', $data) && $data['is_active'] === null) {
            unset($data['is_active']);
        }

        $table = $record->getTable();
        $nameEn = $data['name_en'] ?? $record->name_en;
        $nameAr = $data['name_ar'] ?? $record->name_ar;

        if ((array_key_exists('slug_en', $data) && empty($data['slug_en']))
            || (! array_key_exists('slug_en', $data) && empty($record->slug_en))
        ) {
            $data['slug_en'] = $this->generateUniqueSlugEn($table, $nameEn, $nameAr, (int) $record->id);
        }

        if ((array_key_exists('slug_ar', $data) && empty($data['slug_ar']))
            || (! array_key_exists('slug_ar', $data) && empty($record->slug_ar))
        ) {
            $data['slug_ar'] = $this->generateUniqueSlugAr($table, $nameAr, $nameEn, (int) $record->id);
        }

        $relinked = [];

        DB::transaction(function () use ($record, $data, $hasProductIds, $productIds, &$relinked): void {
            $record->update($data);

            if ($hasProductIds) {
                $relinked = $record->products()->sync($productIds ?? []);
            }
        });

        $this->reindexRelinked($relinked);

        SeoLandingCache::bump();

        return $record->fresh()->loadCount('products')->load($this->linkedProducts());
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function deleteLandingResource(string $modelClass, int|string $id): ?bool
    {
        $record = $modelClass::findOrFail($id);
        $deleted = $record->delete();

        SeoLandingCache::bump();

        return $deleted;
    }

    /** Products linked or unlinked by a sync are not saved, so the search index is told here. */
    private function reindexRelinked(array $changes): void
    {
        $ids = array_merge($changes['attached'] ?? [], $changes['detached'] ?? []);

        if ($ids) {
            Product::query()->whereKey($ids)->searchable();
        }
    }

    /**
     * The attached products with what the admin picker shows, so it does not ask for each one.
     *
     * @return array<string, \Closure>
     */
    private function linkedProducts(): array
    {
        return ['products' => fn ($q) => $q
            ->select(['products.id', 'products.name_ar', 'products.name_en', 'products.sku', 'products.price', 'products.image', 'products.brand_id'])
            ->with('brand:id,name_ar,name_en')];
    }

    private function generateUniqueSlugEn(
        string $table,
        ?string $primaryEn,
        ?string $fallbackAr,
        ?int $ignoreId = null
    ): string {
        return unique_localized_slug($table, $primaryEn, $fallbackAr, $ignoreId, 'item', 'slug_en');
    }

    private function generateUniqueSlugAr(
        string $table,
        ?string $primaryAr,
        ?string $fallbackEn,
        ?int $ignoreId = null
    ): string {
        if ($primaryAr !== null && trim($primaryAr) !== '') {
            $slug = unique_arabic_slug($table, $primaryAr, $ignoreId, 'slug_ar');
            if ($slug !== null) {
                return $slug;
            }
        }

        return unique_localized_slug($table, $fallbackEn, $primaryAr, $ignoreId, 'item', 'slug_ar');
    }
}
