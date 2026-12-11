<?php

use App\Models\Product;
use function Pest\Laravel\getJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('can fetch single product', function () {
    $product = Product::factory()->create();

    $response = getJson("/api/products/{$product->id}");

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                'id',
                'nameEn',
                'price',
                'image',
                'descriptionEn',
            ]
        ]);
});

test('fetch non-existent product returns 404', function () {
    $response = getJson('/api/products/999');

    $response->assertStatus(404);
});

test('storefront product reports whether it is in stock', function () {
    $available = Product::factory()->create();
    $unavailable = Product::factory()->create(['is_available' => false]);

    getJson("/api/products/{$available->id}")->assertOk()->assertJsonPath('data.inStock', true);
    getJson("/api/products/{$unavailable->id}")->assertOk()->assertJsonPath('data.inStock', false);
});
