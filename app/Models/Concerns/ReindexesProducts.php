<?php

namespace App\Models\Concerns;

use App\Models\Product;

/**
 * A product's search record copies the names of its brand, categories, skin types, concerns and
 * ingredients, so renaming or deleting one of those has to send its products to the index again.
 */
trait ReindexesProducts
{
    public static function bootReindexesProducts(): void
    {
        static::updated(function ($model) {
            if ($model->wasChanged(['name_ar', 'name_en'])) {
                $model->products()->searchable();
            }
        });

        // The links are gone once the row is deleted, so the ids are read first.
        $linked = new \WeakMap();

        static::deleting(function ($model) use ($linked) {
            $linked[$model] = $model->products()->pluck('products.id')->all();
        });

        static::deleted(function ($model) use ($linked) {
            Product::query()->whereKey($linked[$model] ?? [])->searchable();
        });
    }
}
