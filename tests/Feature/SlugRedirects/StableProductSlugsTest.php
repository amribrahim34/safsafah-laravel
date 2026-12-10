<?php

use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SlugRedirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
});

function asVisitor(): void
{
    app('auth')->forgetGuards();
    app()->forgetInstance('auth.driver');
}

function adminUpdatePayload(Product $product, array $overrides = []): array
{
    $category = Category::factory()->create();

    return array_merge([
        'name_ar' => $product->name_ar,
        'name_en' => $product->name_en,
        'price' => 200,
        'category_ids' => [$category->id],
        'brand_id' => Brand::factory()->create()->id,
    ], $overrides);
}

test('editing a product name keeps its URL and writes no history', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    $product = Product::factory()->create(['name_en' => 'Old Name', 'slug_en' => 'old-name', 'slug_ar' => 'اسم-قديم']);

    $this->putJson("/api/admin/products/{$product->id}", adminUpdatePayload($product, [
        'name_en' => 'Brand New Name',
        'name_ar' => 'اسم جديد تماما',
    ]))->assertOk();

    $product->refresh();

    expect($product->name_en)->toBe('Brand New Name')
        ->and($product->slug_en)->toBe('old-name')
        ->and($product->slug_ar)->toBe('اسم-قديم')
        ->and(SlugRedirect::count())->toBe(0);
});

test('regenerate_slug rebuilds the URL from the names and keeps the old one redirecting', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    $product = Product::factory()->create(['name_en' => 'Old Name', 'slug_en' => 'old-name', 'slug_ar' => 'اسم-قديم']);

    $this->putJson("/api/admin/products/{$product->id}", adminUpdatePayload($product, [
        'name_en' => 'Fresh Name',
        'name_ar' => 'اسم جديد',
        'regenerate_slug' => true,
    ]))->assertOk();

    $product->refresh();

    expect($product->slug_en)->toBe('fresh-name')
        ->and($product->slug_ar)->toBe('اسم-جديد')
        ->and(SlugRedirect::where('entity_id', $product->id)->pluck('old_slug')->sort()->values()->all())
        ->toBe(collect(['old-name', 'اسم-قديم'])->sort()->values()->all());

    asVisitor();
    $this->getJson('/api/products/old-name')->assertOk()->assertJsonPath('data.slugEn', 'fresh-name');
});

test('three explicit regenerations still leave one hop for every old URL', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    $product = Product::factory()->create(['name_en' => 'One', 'slug_en' => 'one', 'slug_ar' => 'واحد']);

    foreach (['Two Name', 'Three Name', 'Four Name'] as $i => $name) {
        $this->putJson("/api/admin/products/{$product->id}", adminUpdatePayload($product, [
            'name_en' => $name,
            'name_ar' => 'اسم '.($i + 2),
            'regenerate_slug' => true,
        ]))->assertOk();
    }

    asVisitor();

    foreach (['one', 'two-name', 'three-name', 'four-name'] as $slug) {
        $this->getJson("/api/products/{$slug}")->assertOk()->assertJsonPath('data.slugEn', 'four-name');
    }
});

test('a product without a slug gets one on the next edit', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    $product = Product::factory()->create(['name_en' => 'No Slug Yet', 'name_ar' => 'بدون رابط', 'slug_en' => null, 'slug_ar' => null]);

    $this->putJson("/api/admin/products/{$product->id}", adminUpdatePayload($product))->assertOk();

    $product->refresh();

    expect($product->slug_en)->toBe('no-slug-yet')->and($product->slug_ar)->toBe('بدون-رابط');
});
