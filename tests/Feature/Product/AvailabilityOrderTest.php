<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SkinConcern;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

/** The sold-out product is the newest and the first created, so every old ordering would put it first. */
function soldOutAndAvailable(array $attributes = []): array
{
    $soldOut = Product::factory()->create($attributes + ['is_available' => false, 'updated_at' => now()]);
    $available = Product::factory()->create($attributes + ['is_available' => true, 'updated_at' => now()->subDay()]);

    return [$soldOut, $available];
}

test('the products list shows available products before sold-out ones, across pages', function () {
    [$soldOut, $available] = soldOutAndAvailable();

    getJson('/api/products?limit=1')->assertOk()->assertJsonPath('data.0.id', $available->id);
    getJson('/api/products?limit=1&page=2')->assertOk()->assertJsonPath('data.0.id', $soldOut->id);
});

test('inStock leaves sold-out products out of the list and its total', function () {
    [, $available] = soldOutAndAvailable();

    getJson('/api/products?inStock=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $available->id);

    getJson('/api/products?inStock=0')->assertOk()->assertJsonCount(2, 'data');
});

test('a brand page lists available products first', function () {
    $brand = Brand::factory()->create();
    [$soldOut, $available] = soldOutAndAvailable(['brand_id' => $brand->id]);

    getJson("/api/brands/{$brand->slug}")
        ->assertOk()
        ->assertJsonPath('data.products.data.0.id', $available->id)
        ->assertJsonPath('data.products.data.1.id', $soldOut->id);
});

test('a category page lists available products first', function () {
    $category = Category::factory()->create();
    [$soldOut, $available] = soldOutAndAvailable();
    $category->products()->attach([$soldOut->id, $available->id]);

    getJson("/api/categories/{$category->slug}")
        ->assertOk()
        ->assertJsonPath('data.products.data.0.id', $available->id)
        ->assertJsonPath('data.products.data.1.id', $soldOut->id);
});

test('a concern page lists available products first under every sort', function (?string $sort) {
    $concern = SkinConcern::factory()->create();
    [$soldOut, $available] = soldOutAndAvailable(['price' => 100]);
    $soldOut->forceFill(['price' => $sort === 'price_desc' ? 900 : 10, 'created_at' => now()->addDay()])->save();
    $concern->products()->attach([$soldOut->id, $available->id]);

    getJson("/api/skin-concerns/{$concern->slug_en}".($sort ? "?sort={$sort}" : ''))
        ->assertOk()
        ->assertJsonPath('data.products.data.0.id', $available->id);
})->with([null, 'price_asc', 'price_desc', 'rating']);

test('the home page new arrivals put available products first', function () {
    [, $available] = soldOutAndAvailable();

    getJson('/api/home')->assertOk()->assertJsonPath('data.newArrivals.0.id', $available->id);
});
