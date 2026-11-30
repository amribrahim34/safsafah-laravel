<?php

use App\Models\Product;
use App\Models\ProductMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('backfill product media migration is idempotent, skips empty images and already-migrated products, and has a safe down()', function () {
    $migration = require database_path('migrations/2026_11_30_000002_backfill_product_media_from_products_image.php');

    // Legacy product with relative path and no media rows
    $legacyLocal = Product::factory()->create(['image' => 'products/legacy-local.jpg']);

    // Legacy product with full https URL and no media rows
    $legacyUrl = Product::factory()->create(['image' => 'https://cdn.example.com/legacy.jpg']);

    // Product with empty / null image (must be skipped)
    $noImage = Product::factory()->create(['image' => null]);
    $blankImage = Product::factory()->create(['image' => '   ']);

    // Product that already has media rows (must be skipped)
    $alreadyHasMedia = Product::factory()->create(['image' => 'products/existing-primary.jpg']);
    ProductMedia::factory()->primary()->create([
        'product_id' => $alreadyHasMedia->id,
        'path' => 'products/existing-primary.jpg',
        'mime' => 'image/jpeg',
        'size_bytes' => 54321,
        'sort_order' => 0,
    ]);

    // First up() run backfills legacy products
    $migration->up();

    expect(ProductMedia::query()->where('product_id', $legacyLocal->id)->count())->toBe(1)
        ->and(ProductMedia::query()->where('product_id', $legacyUrl->id)->count())->toBe(1)
        ->and(ProductMedia::query()->where('product_id', $noImage->id)->count())->toBe(0)
        ->and(ProductMedia::query()->where('product_id', $blankImage->id)->count())->toBe(0)
        ->and(ProductMedia::query()->where('product_id', $alreadyHasMedia->id)->count())->toBe(1);

    $migratedLocal = ProductMedia::query()->where('product_id', $legacyLocal->id)->firstOrFail();
    expect($migratedLocal->type)->toBe('image')
        ->and($migratedLocal->is_primary)->toBeTrue()
        ->and($migratedLocal->sort_order)->toBe(0)
        ->and($migratedLocal->path)->toBe('products/legacy-local.jpg');

    $migratedUrl = ProductMedia::query()->where('product_id', $legacyUrl->id)->firstOrFail();
    expect($migratedUrl->path)->toBe('https://cdn.example.com/legacy.jpg')
        ->and($migratedUrl->url)->toBe('https://cdn.example.com/legacy.jpg');

    // Second up() run is idempotent -> no duplicates created
    $migration->up();

    expect(ProductMedia::query()->where('product_id', $legacyLocal->id)->count())->toBe(1)
        ->and(ProductMedia::query()->where('product_id', $legacyUrl->id)->count())->toBe(1)
        ->and(ProductMedia::query()->where('product_id', $alreadyHasMedia->id)->count())->toBe(1);

    // down() reverses only backfilled rows and never deletes or alters products.image
    $migration->down();

    expect(DB::table('products')->where('id', $legacyLocal->id)->value('image'))->toBe('products/legacy-local.jpg')
        ->and(DB::table('products')->where('id', $legacyUrl->id)->value('image'))->toBe('https://cdn.example.com/legacy.jpg')
        ->and(ProductMedia::query()->where('product_id', $legacyLocal->id)->count())->toBe(0)
        ->and(ProductMedia::query()->where('product_id', $legacyUrl->id)->count())->toBe(0)
        ->and(ProductMedia::query()->where('product_id', $alreadyHasMedia->id)->count())->toBe(1);
});
