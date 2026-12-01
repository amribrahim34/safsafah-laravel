<?php

use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function createGtinProductPayload(array $overrides = []): array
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

test('admin store and update accept valid GTINs and reject invalid ones with a clear message', function (string $gtin, bool $shouldPass, ?string $expectedMessageFragment = null) {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $storePayload = createGtinProductPayload(['gtin' => $gtin]);
    $storeResponse = $this->postJson('/api/admin/products', $storePayload);

    if ($shouldPass) {
        $storeResponse->assertCreated()
            ->assertJsonPath('data.gtin', $gtin);

        $productId = $storeResponse->json('data.id');
        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'gtin' => $gtin,
        ]);

        $updatePayload = createGtinProductPayload(['gtin' => $gtin]);
        $this->putJson("/api/admin/products/{$productId}", $updatePayload)
            ->assertOk()
            ->assertJsonPath('data.gtin', $gtin);
    } else {
        $storeResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['gtin']);

        if ($expectedMessageFragment !== null) {
            expect($storeResponse->json('errors.gtin.0'))->toContain($expectedMessageFragment);
        }

        $existing = Product::factory()->create();
        $updatePayload = createGtinProductPayload(['gtin' => $gtin]);
        $updateResponse = $this->putJson("/api/admin/products/{$existing->id}", $updatePayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['gtin']);

        if ($expectedMessageFragment !== null) {
            expect($updateResponse->json('errors.gtin.0'))->toContain($expectedMessageFragment);
        }
    }
})->with([
    'valid GTIN-8' => ['96385074', true],
    'valid GTIN-12' => ['036000291452', true],
    'valid GTIN-13' => ['4006381333931', true],
    'valid GTIN-14' => ['10614141000415', true],
    'non-digits rejected' => ['400638133393A', false, 'digits'],
    'spaces rejected' => ['4006 381333931', false, 'digits'],
    'invalid length 7 rejected' => ['9638507', false, '8, 12, 13, or 14'],
    'invalid length 10 rejected' => ['1234567890', false, '8, 12, 13, or 14'],
    'invalid length 15 rejected' => ['106141410004150', false, '8, 12, 13, or 14'],
    'invalid check digit GTIN-8 rejected' => ['96385075', false, 'check digit'],
    'invalid check digit GTIN-12 rejected' => ['036000291459', false, 'check digit'],
    'invalid check digit GTIN-13 rejected' => ['4006381333932', false, 'check digit'],
    'invalid check digit GTIN-14 rejected' => ['10614141000416', false, 'check digit'],
]);

test('admin store and update allow null or omitted gtin', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $storeResponse = $this->postJson('/api/admin/products', createGtinProductPayload());
    $storeResponse->assertCreated()
        ->assertJsonPath('data.gtin', null);

    $productId = $storeResponse->json('data.id');

    $this->putJson("/api/admin/products/{$productId}", createGtinProductPayload(['gtin' => null]))
        ->assertOk()
        ->assertJsonPath('data.gtin', null);
});

test('product API resources return gtin when set and null when empty across admin, website, and app', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $withGtin = Product::factory()->create([
        'gtin' => '4006381333931',
    ]);
    $withoutGtin = Product::factory()->create([
        'gtin' => '',
    ]);

    $this->getJson("/api/admin/products/{$withGtin->id}")
        ->assertOk()
        ->assertJsonPath('data.gtin', '4006381333931');

    $this->getJson("/api/admin/products/{$withoutGtin->id}")
        ->assertOk()
        ->assertJsonPath('data.gtin', null);

    $this->app['auth']->forgetGuards();

    foreach (['/api/products', '/api/app/products'] as $listEndpoint) {
        $this->getJson($listEndpoint)
            ->assertOk()
            ->assertJsonFragment(['id' => $withGtin->id, 'gtin' => '4006381333931'])
            ->assertJsonFragment(['id' => $withoutGtin->id, 'gtin' => null]);
    }

    foreach (["/api/products/{$withGtin->id}", "/api/app/products/{$withGtin->id}"] as $showEndpoint) {
        $this->getJson($showEndpoint)
            ->assertOk()
            ->assertJsonPath('data.gtin', '4006381333931');
    }

    foreach (["/api/products/{$withoutGtin->id}", "/api/app/products/{$withoutGtin->id}"] as $showEndpoint) {
        $this->getJson($showEndpoint)
            ->assertOk()
            ->assertJsonPath('data.gtin', null);
    }
});

test('merchant feed outputs g:gtin only when set and valid and keeps identifier_exists=no otherwise', function () {
    $tempFeedDir = sys_get_temp_dir().'/safsafah-gtin-feed-test-'.uniqid('', true);
    File::ensureDirectoryExists($tempFeedDir);
    config()->set('feeds.google_merchant.storage_directory', $tempFeedDir);

    try {
        Product::factory()->create([
            'sku' => 'VALID-GTIN',
            'name_en' => 'Product With Valid GTIN',
            'name_ar' => 'منتج بباركود صحيح',
            'slug_en' => 'product-with-valid-gtin',
            'slug_ar' => 'product-with-valid-gtin-ar',
            'image' => 'products/valid-gtin.jpg',
            'gtin' => '4006381333931',
            'price' => 199.00,
        ]);

        Product::factory()->create([
            'sku' => 'EMPTY-GTIN',
            'name_en' => 'Product Without GTIN',
            'name_ar' => 'منتج بدون باركود',
            'slug_en' => 'product-without-gtin',
            'slug_ar' => 'product-without-gtin-ar',
            'image' => 'products/empty-gtin.jpg',
            'gtin' => null,
            'price' => 149.00,
        ]);

        Product::factory()->create([
            'sku' => 'INVALID-GTIN',
            'name_en' => 'Product With Invalid GTIN',
            'name_ar' => 'منتج بباركود غير صحيح',
            'slug_en' => 'product-with-invalid-gtin',
            'slug_ar' => 'product-with-invalid-gtin-ar',
            'image' => 'products/invalid-gtin.jpg',
            'gtin' => '4006381333932',
            'price' => 179.00,
        ]);

        $this->artisan('feeds:google-merchant')->assertSuccessful();

        foreach (['en', 'ar'] as $locale) {
            $xml = File::get("{$tempFeedDir}/google-merchant-{$locale}.xml");
            $dom = new DOMDocument();
            expect($dom->loadXML($xml))->toBeTrue();

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('g', 'http://base.google.com/ns/1.0');

            $validGtinNodes = $xpath->query("//item[g:id='VALID-GTIN']/g:gtin");
            expect($validGtinNodes->length)->toBe(1)
                ->and($validGtinNodes->item(0)->textContent)->toBe('4006381333931');
            expect($xpath->query("//item[g:id='VALID-GTIN']/g:identifier_exists")->item(0)->textContent)->toBe('yes');

            expect($xpath->query("//item[g:id='EMPTY-GTIN']/g:gtin")->length)->toBe(0);
            expect($xpath->query("//item[g:id='EMPTY-GTIN']/g:identifier_exists")->item(0)->textContent)->toBe('no');

            expect($xpath->query("//item[g:id='INVALID-GTIN']/g:gtin")->length)->toBe(0);
            expect($xpath->query("//item[g:id='INVALID-GTIN']/g:identifier_exists")->item(0)->textContent)->toBe('no');
        }

        // Verify TSV output includes valid GTIN and leaves empty/invalid GTIN blank
        $tsv = File::get("{$tempFeedDir}/google-merchant-en.tsv");
        $lines = array_values(array_filter(explode("\n", trim($tsv))));
        $headers = explode("\t", $lines[0]);
        $gtinIdx = array_search('gtin', $headers, true);
        $idIdx = array_search('id', $headers, true);
        $identifierExistsIdx = array_search('identifier_exists', $headers, true);

        expect($gtinIdx)->not->toBeFalse();

        $rowsById = [];
        foreach (array_slice($lines, 1) as $line) {
            $cols = explode("\t", $line);
            $rowsById[$cols[$idIdx]] = $cols;
        }

        expect($rowsById['VALID-GTIN'][$gtinIdx])->toBe('4006381333931')
            ->and($rowsById['VALID-GTIN'][$identifierExistsIdx])->toBe('yes')
            ->and($rowsById['EMPTY-GTIN'][$gtinIdx])->toBe('')
            ->and($rowsById['EMPTY-GTIN'][$identifierExistsIdx])->toBe('no')
            ->and($rowsById['INVALID-GTIN'][$gtinIdx])->toBe('')
            ->and($rowsById['INVALID-GTIN'][$identifierExistsIdx])->toBe('no');
    } finally {
        File::deleteDirectory($tempFeedDir);
    }
});
