<?php

use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function createProductPayload(array $overrides = []): array
{
    $brand = Brand::factory()->create();
    $category = Category::factory()->create();

    return array_merge([
        'name_ar' => 'سيروم فيتامين سي',
        'name_en' => 'Vitamin C Serum',
        'description_ar' => 'وصف المنتج',
        'description_en' => 'Product description',
        'price' => 250,
        'sku' => 'SKU-'.uniqid(),
        'brand_id' => $brand->id,
        'category_ids' => [$category->id],
    ], $overrides);
}

test('admin store and update accept valid YouTube and direct video URLs and reject invalid ones', function (string $url, bool $shouldPass) {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $storePayload = createProductPayload(['video_url' => $url]);
    $storeResponse = $this->postJson('/api/admin/products', $storePayload);

    if ($shouldPass) {
        $storeResponse->assertCreated()
            ->assertJsonPath('data.video_url', $url);

        $productId = $storeResponse->json('data.id');
        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'video_url' => $url,
        ]);

        $updatePayload = createProductPayload(['video_url' => $url]);
        $this->putJson("/api/admin/products/{$productId}", $updatePayload)
            ->assertOk()
            ->assertJsonPath('data.video_url', $url);
    } else {
        $storeResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['video_url']);

        $existing = Product::factory()->create();
        $updatePayload = createProductPayload(['video_url' => $url]);
        $this->putJson("/api/admin/products/{$existing->id}", $updatePayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['video_url']);
    }
})->with([
    'youtube watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', true],
    'youtube short link' => ['https://youtu.be/dQw4w9WgXcQ', true],
    'youtube shorts' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', true],
    'direct mp4' => ['https://cdn.example.com/videos/demo.mp4', true],
    'direct webm with query' => ['https://cdn.example.com/videos/demo.webm?v=1', true],
    'vimeo rejected' => ['https://vimeo.com/123456', false],
    'youtube watch without v rejected' => ['https://www.youtube.com/watch', false],
    'youtu.be without id rejected' => ['https://youtu.be/', false],
    'mov rejected' => ['https://cdn.example.com/videos/demo.mov', false],
    'plain text rejected' => ['not-a-url', false],
    'javascript scheme rejected' => ['javascript:alert(1)', false],
]);

test('admin store and update allow null or omitted video_url', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $storeResponse = $this->postJson('/api/admin/products', createProductPayload());
    $storeResponse->assertCreated()
        ->assertJsonPath('data.video_url', null);

    $productId = $storeResponse->json('data.id');

    $this->putJson("/api/admin/products/{$productId}", createProductPayload(['video_url' => null]))
        ->assertOk()
        ->assertJsonPath('data.video_url', null);
});

test('product API resources return video_url when set and null when empty across admin, website, and app', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $withVideo = Product::factory()->create([
        'video_url' => 'https://youtu.be/dQw4w9WgXcQ',
    ]);
    $withoutVideo = Product::factory()->create([
        'video_url' => '',
    ]);

    $this->getJson("/api/admin/products/{$withVideo->id}")
        ->assertOk()
        ->assertJsonPath('data.video_url', 'https://youtu.be/dQw4w9WgXcQ');

    $this->getJson("/api/admin/products/{$withoutVideo->id}")
        ->assertOk()
        ->assertJsonPath('data.video_url', null);

    $this->app['auth']->forgetGuards();

    foreach (['/api/products', '/api/app/products'] as $listEndpoint) {
        $this->getJson($listEndpoint)
            ->assertOk()
            ->assertJsonFragment(['id' => $withVideo->id, 'video_url' => 'https://youtu.be/dQw4w9WgXcQ'])
            ->assertJsonFragment(['id' => $withoutVideo->id, 'video_url' => null]);
    }

    foreach (["/api/products/{$withVideo->id}", "/api/app/products/{$withVideo->id}"] as $showEndpoint) {
        $this->getJson($showEndpoint)
            ->assertOk()
            ->assertJsonPath('data.video_url', 'https://youtu.be/dQw4w9WgXcQ');
    }

    foreach (["/api/products/{$withoutVideo->id}", "/api/app/products/{$withoutVideo->id}"] as $showEndpoint) {
        $this->getJson($showEndpoint)
            ->assertOk()
            ->assertJsonPath('data.video_url', null);
    }
});

test('merchant feed command includes g:video_link when video_url is set and skips it when empty', function () {
    $tempFeedDir = sys_get_temp_dir().'/safsafah-video-feed-test-'.uniqid('', true);
    File::ensureDirectoryExists($tempFeedDir);
    config()->set('feeds.google_merchant.storage_directory', $tempFeedDir);

    try {
        Product::factory()->create([
            'sku' => 'WITH-VIDEO',
            'name_en' => 'Product With Video',
            'name_ar' => 'منتج بفيديو',
            'slug_en' => 'product-with-video',
            'slug_ar' => 'product-with-video-ar',
            'image' => 'products/with-video.jpg',
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'price' => 199.00,
        ]);

        Product::factory()->create([
            'sku' => 'NO-VIDEO',
            'name_en' => 'Product Without Video',
            'name_ar' => 'منتج بدون فيديو',
            'slug_en' => 'product-without-video',
            'slug_ar' => 'product-without-video-ar',
            'image' => 'products/no-video.jpg',
            'video_url' => null,
            'price' => 149.00,
        ]);

        $this->artisan('feeds:google-merchant')->assertSuccessful();

        foreach (['en', 'ar'] as $locale) {
            $xml = File::get("{$tempFeedDir}/google-merchant-{$locale}.xml");
            $dom = new DOMDocument();
            expect($dom->loadXML($xml))->toBeTrue();

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('g', 'http://base.google.com/ns/1.0');

            $withVideoNodes = $xpath->query("//item[g:id='WITH-VIDEO']/g:video_link");
            expect($withVideoNodes->length)->toBe(1);
            expect($withVideoNodes->item(0)->textContent)->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ');

            $withoutVideoNodes = $xpath->query("//item[g:id='NO-VIDEO']/g:video_link");
            expect($withoutVideoNodes->length)->toBe(0);
        }
    } finally {
        File::deleteDirectory($tempFeedDir);
    }
});
