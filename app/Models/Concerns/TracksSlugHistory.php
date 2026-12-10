<?php

namespace App\Models\Concerns;

use App\Services\Slug\SlugRedirectService;

/**
 * Records every slug an entity gives up, however it was changed (admin, import, tinker).
 * Models list their URL columns in slugHistoryColumns().
 */
trait TracksSlugHistory
{
    /**
     * @return array<string, string|null> column => locale hint ('en' | 'ar' | null)
     */
    abstract protected function slugHistoryColumns(): array;

    public static function bootTracksSlugHistory(): void
    {
        static::updating(function ($model): void {
            $history = app(SlugRedirectService::class);

            foreach ($model->slugHistoryColumns() as $column => $locale) {
                if (! $model->isDirty($column)) {
                    continue;
                }

                $old = $model->getOriginal($column);
                $new = $model->getAttribute($column);

                if ($old !== null && $old !== '' && $old !== $new) {
                    $history->record($model->getTable(), (int) $model->getKey(), (string) $old, $locale);
                }
            }
        });

        static::saved(function ($model): void {
            $history = app(SlugRedirectService::class);

            foreach (array_keys($model->slugHistoryColumns()) as $column) {
                // Skip the query on ordinary saves (stock, price, ...): only a new or changed slug can clash.
                if ($model->wasRecentlyCreated || $model->wasChanged($column)) {
                    $history->forget($model->getTable(), $model->getAttribute($column));
                }
            }
        });
    }
}
