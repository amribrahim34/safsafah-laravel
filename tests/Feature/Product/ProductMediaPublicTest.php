<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('legacy product without product_media rows serializes images as [image] and falls back cleanly on Website and App endpoints', function () {
    $product = Product::factory()->create([
        'image' => 'products/legacy-serum.jpg',
    ]);

    // List endpoints return image & images, and omit media
    foreach (['/api/products', '/api/app/products'] as $listEndpoint) {
        $listResponse = $this->getJson($listEndpoint);
        $listResponse->assertOk()
            ->assertJsonPath('data.0.image', asset('storage/products/legacy-serum.jpg'))
            ->assertJsonPath('data.0.images', [asset('storage/products/legacy-serum.jpg')]);

        expect($listResponse->json('data.0'))->not->toHaveKey('media');
    }

    // Show endpoints include media fallback
    foreach (["/api/products/{$product->id}", "/api/app/products/{$product->id}"] as $showEndpoint) {
        $showResponse = $this->getJson($showEndpoint);
        $showResponse->assertOk()
            ->assertJsonPath('data.image', asset('storage/products/legacy-serum.jpg'))
            ->assertJsonPath('data.images', [asset('storage/products/legacy-serum.jpg')])
            ->assertJsonPath('data.media', [[
                'type' => 'image',
                'url' => asset('storage/products/legacy-serum.jpg'),
                'thumbnail' => null,
                'alt' => null,
            ]]);
    }
});

test('product with no image and no media serializes images and media as empty arrays', function () {
    $product = Product::factory()->create(['image' => null]);

    $this->getJson('/api/products')
        ->assertOk()
        ->assertJsonPath('data.0.image', null)
        ->assertJsonPath('data.0.images', []);

    $this->getJson("/api/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('data.image', null)
        ->assertJsonPath('data.images', [])
        ->assertJsonPath('data.media', []);
});

test('public product show orders primary image at index 0, keeps remaining images and videos in sort_order, and chooses alt by locale', function () {
    $product = Product::factory()->create(['image' => 'products/99/primary.jpg']);

    ProductMedia::factory()->create([
        'product_id' => $product->id,
        'type' => 'image',
        'path' => 'products/99/secondary-first.jpg',
        'alt_ar' => 'ثانوي أول',
        'alt_en' => 'Secondary first',
        'sort_order' => 0,
        'is_primary' => false,
    ]);

    ProductMedia::factory()->video()->create([
        'product_id' => $product->id,
        'path' => 'products/99/demo.mp4',
        'thumbnail_path' => 'products/99/demo-thumb.jpg',
        'alt_ar' => 'فيديو',
        'alt_en' => 'Demo clip',
        'sort_order' => 1,
    ]);

    ProductMedia::factory()->primary()->create([
        'product_id' => $product->id,
        'type' => 'image',
        'path' => 'products/99/primary.jpg',
        'alt_ar' => 'الصورة الرئيسية',
        'alt_en' => 'Primary shot',
        'sort_order' => 2,
    ]);

    ProductMedia::factory()->create([
        'product_id' => $product->id,
        'type' => 'image',
        'path' => 'products/99/secondary-last.jpg',
        'alt_ar' => 'ثانوي أخير',
        'alt_en' => 'Secondary last',
        'sort_order' => 3,
        'is_primary' => false,
    ]);

    $expectedImages = [
        asset('storage/products/99/primary.jpg'),
        asset('storage/products/99/secondary-first.jpg'),
        asset('storage/products/99/secondary-last.jpg'),
    ];

    // English show (Website & App)
    foreach (["/api/products/{$product->id}", "/api/app/products/{$product->id}"] as $endpoint) {
        $this->getJson($endpoint, ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.image', asset('storage/products/99/primary.jpg'))
            ->assertJsonPath('data.images', $expectedImages)
            ->assertJsonPath('data.media', [
                [
                    'type' => 'image',
                    'url' => asset('storage/products/99/primary.jpg'),
                    'thumbnail' => null,
                    'alt' => 'Primary shot',
                ],
                [
                    'type' => 'image',
                    'url' => asset('storage/products/99/secondary-first.jpg'),
                    'thumbnail' => null,
                    'alt' => 'Secondary first',
                ],
                [
                    'type' => 'video',
                    'url' => asset('storage/products/99/demo.mp4'),
                    'thumbnail' => asset('storage/products/99/demo-thumb.jpg'),
                    'alt' => 'Demo clip',
                ],
                [
                    'type' => 'image',
                    'url' => asset('storage/products/99/secondary-last.jpg'),
                    'thumbnail' => null,
                    'alt' => 'Secondary last',
                ],
            ]);
    }

    // Arabic show chooses alt_ar
    $this->getJson("/api/products/{$product->id}", ['Accept-Language' => 'ar'])
        ->assertOk()
        ->assertJsonPath('data.media.0.alt', 'الصورة الرئيسية')
        ->assertJsonPath('data.media.1.alt', 'ثانوي أول')
        ->assertJsonPath('data.media.2.alt', 'فيديو')
        ->assertJsonPath('data.media.3.alt', 'ثانوي أخير');

    // Category/Brand listing cards include images but omit media
    $category = Category::factory()->create(['slug' => 'serums']);
    $brand = Brand::factory()->create(['slug' => 'anua']);
    $product->update(['brand_id' => $brand->id]);
    $product->categories()->attach($category->id);

    $catList = $this->getJson('/api/categories/serums')->assertOk();
    expect($catList->json('data.products.data.0.images'))->toBe($expectedImages)
        ->and($catList->json('data.products.data.0'))->not->toHaveKey('media');
});

test('listing endpoints eager load product_media without N+1 queries', function () {
    $products = Product::factory()->count(8)->create();

    foreach ($products as $product) {
        ProductMedia::factory()->primary()->create([
            'product_id' => $product->id,
            'path' => "products/{$product->id}/main.jpg",
            'sort_order' => 0,
        ]);
        ProductMedia::factory()->create([
            'product_id' => $product->id,
            'path' => "products/{$product->id}/alt.jpg",
            'sort_order' => 1,
        ]);
    }

    DB::enableQueryLog();
    DB::flushQueryLog();

    $response = $this->getJson('/api/products?limit=8');
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $response->assertOk()->assertJsonCount(8, 'data');

    $mediaQueries = collect($queries)->filter(
        fn (array $q): bool => str_contains($q['query'], 'product_media')
    );

    expect($mediaQueries)->toHaveCount(1);

    // Same N+1 check for mobile /api/app/products
    DB::enableQueryLog();
    DB::flushQueryLog();

    $appResponse = $this->getJson('/api/app/products?limit=8');
    $appQueries = DB::getQueryLog();
    DB::disableQueryLog();

    $appResponse->assertOk()->assertJsonCount(8, 'data');

    $appMediaQueries = collect($appQueries)->filter(
        fn (array $q): bool => str_contains($q['query'], 'product_media')
    );

    expect($appMediaQueries)->toHaveCount(1);
});
