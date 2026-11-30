<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Backfill primary product_media rows from legacy products.image values.
     */
    public function up(): void
    {
        if (! Schema::hasTable('product_media') || ! Schema::hasTable('products')) {
            return;
        }

        $now = now();

        DB::table('products')
            ->select(['id', 'image'])
            ->whereNotNull('image')
            ->where('image', '!=', '')
            ->orderBy('id')
            ->chunkById(200, function ($products) use ($now): void {
                $productIds = $products->pluck('id')->all();

                $existingProductIds = DB::table('product_media')
                    ->whereIn('product_id', $productIds)
                    ->distinct()
                    ->pluck('product_id')
                    ->flip();

                $rowsToInsert = [];

                foreach ($products as $product) {
                    $path = trim((string) $product->image);

                    if ($path === '' || $existingProductIds->has($product->id)) {
                        continue;
                    }

                    $rowsToInsert[] = [
                        'product_id' => $product->id,
                        'type' => 'image',
                        'path' => $path,
                        'thumbnail_path' => null,
                        'alt_ar' => null,
                        'alt_en' => null,
                        'sort_order' => 0,
                        'is_primary' => true,
                        'mime' => null,
                        'size_bytes' => null,
                        'width' => null,
                        'height' => null,
                        'duration_seconds' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($rowsToInsert !== []) {
                    DB::table('product_media')->insert($rowsToInsert);
                }
            });
    }

    /**
     * Reverse only backfilled legacy media rows without altering products.image.
     */
    public function down(): void
    {
        if (! Schema::hasTable('product_media') || ! Schema::hasTable('products')) {
            return;
        }

        DB::table('product_media')
            ->where('type', 'image')
            ->where('is_primary', true)
            ->where('sort_order', 0)
            ->whereNull('mime')
            ->whereNull('size_bytes')
            ->whereExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('products')
                    ->whereColumn('products.id', 'product_media.product_id')
                    ->whereColumn('products.image', 'product_media.path');
            })
            ->delete();
    }
};
