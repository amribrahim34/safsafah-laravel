<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\SlugRedirect;
use Illuminate\Console\Command;

class ImportSlugRedirects extends Command
{
    protected $signature = 'slugs:import-redirects
        {path? : CSV with columns locale, old_slug, product_id (default: database/seeders/data/product_redirects_by_id.csv)}
        {--dry-run : Report what would be imported without writing}';

    protected $description = 'Import retired product slugs so old URLs keep redirecting to the product\'s current slug';

    public function handle(): int
    {
        $path = $this->argument('path') ?: database_path('seeders/data/product_redirects_by_id.csv');

        if (! is_file($path) || ($handle = fopen($path, 'r')) === false) {
            $this->error("Cannot read {$path}");

            return self::FAILURE;
        }

        $header = fgetcsv($handle, 0, ',', '"', '');
        $columns = is_array($header) ? array_flip(array_map(fn ($h) => trim((string) $h, "\xEF\xBB\xBF \t"), $header)) : [];

        foreach (['locale', 'old_slug', 'product_id'] as $required) {
            if (! isset($columns[$required])) {
                $this->error("Missing column: {$required}");

                return self::FAILURE;
            }
        }

        $dry = (bool) $this->option('dry-run');
        $stats = ['imported' => 0, 'already_known' => 0, 'missing_product' => 0, 'is_current_slug' => 0, 'owned_by_other' => 0];
        $liveSlugOwners = [];

        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $oldSlug = trim((string) ($row[$columns['old_slug']] ?? ''));
            $locale = trim((string) ($row[$columns['locale']] ?? ''));
            $productId = (int) ($row[$columns['product_id']] ?? 0);

            if ($oldSlug === '' || $productId === 0) {
                continue;
            }

            $product = Product::query()->find($productId, ['id', 'slug_en', 'slug_ar']);

            if (! $product) {
                $stats['missing_product']++;

                continue;
            }

            if ($oldSlug === $product->slug_en || $oldSlug === $product->slug_ar) {
                $stats['is_current_slug']++;

                continue;
            }

            // A live slug of another product always wins over history.
            $liveSlugOwners[$oldSlug] ??= Product::query()
                ->where(fn ($q) => $q->where('slug_en', $oldSlug)->orWhere('slug_ar', $oldSlug))
                ->exists();

            if ($liveSlugOwners[$oldSlug]) {
                $stats['owned_by_other']++;

                continue;
            }

            if (SlugRedirect::query()->where('entity_type', 'products')->where('old_slug', $oldSlug)->exists()) {
                $stats['already_known']++;

                continue;
            }

            if (! $dry) {
                SlugRedirect::query()->create([
                    'entity_type' => 'products',
                    'entity_id' => $productId,
                    'old_slug' => $oldSlug,
                    'locale' => in_array($locale, ['en', 'ar'], true) ? $locale : null,
                ]);
            }

            $stats['imported']++;
        }

        fclose($handle);

        $this->table(['result', 'rows'], collect($stats)->map(fn ($n, $k) => [$k, $n])->values()->all());
        $this->info($dry ? 'Dry run: nothing written.' : 'Done.');

        return self::SUCCESS;
    }
}
