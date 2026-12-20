<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use function Pest\Laravel\getJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function productIn(Category $category, array $attributes = []): Product
{
    $product = Product::factory()->create($attributes);
    $product->categories()->attach($category->id);

    return $product;
}

test('similar products share a category and never include the product itself', function () {
    $serums = Category::factory()->create();
    $masks = Category::factory()->create();

    $current = productIn($serums);
    $sibling = productIn($serums);
    $other = productIn($masks);

    $ids = collect(getJson("/api/products/{$current->id}/similar")->assertOk()->json('data'))->pluck('id');

    expect($ids)->toContain($sibling->id)
        ->not->toContain($current->id);
    // The unrelated product only appears as filler, after the real match.
    expect($ids->first())->toBe($sibling->id);
    expect($ids)->toContain($other->id);
});

test('same-category products rank above same-brand ones and in-stock lead', function () {
    $category = Category::factory()->create();
    $brand = Brand::factory()->create();

    $current = productIn($category, ['brand_id' => $brand->id]);
    $sameBrandOnly = Product::factory()->create(['brand_id' => $brand->id]);
    $sameCategory = productIn($category);
    $soldOut = productIn($category, ['is_available' => false]);

    $ids = collect(getJson("/api/products/{$current->id}/similar")->assertOk()->json('data'))->pluck('id')->all();

    expect($ids[0])->toBe($sameCategory->id);
    expect(array_search($soldOut->id, $ids))->toBeGreaterThan(array_search($sameBrandOnly->id, $ids));
});

test('the limit is respected and the product can be found by slug', function () {
    $category = Category::factory()->create();
    $current = productIn($category);
    foreach (range(1, 5) as $_) {
        productIn($category);
    }

    getJson("/api/products/{$current->slug_en}/similar?limit=3")->assertOk()->assertJsonCount(3, 'data');
});

test('an unknown product has no similar products', function () {
    getJson('/api/products/999/similar')->assertNotFound();
});
