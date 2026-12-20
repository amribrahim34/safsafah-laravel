<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

test('the home sections come in order, with their titles, filters and products', function () {
    $sun = Category::factory()->create(['id' => 19, 'name_ar' => 'واقي شمس للوجه']);
    $anua = Brand::factory()->create(['id' => 7, 'name_ar' => 'أنوا']);
    $sunProduct = Product::factory()->create();
    $sunProduct->categories()->attach($sun->id);
    $anuaProduct = Product::factory()->create(['brand_id' => $anua->id]);

    $response = getJson('/api/app/home/sections')->assertOk();

    expect(collect($response->json('data'))->pluck('key')->all())->toBe(['sunscreen', 'anua']);
    $response
        ->assertJsonPath('data.0.titleEn', 'Sunscreen')
        ->assertJsonPath('data.0.titleAr', 'واقي الشمس')
        ->assertJsonPath('data.0.kind', 'category')
        ->assertJsonPath('data.0.categoryIds', [19])
        ->assertJsonPath('data.0.brandIds', [])
        ->assertJsonPath('data.0.products.0.id', $sunProduct->id)
        ->assertJsonPath('data.1.kind', 'brand')
        ->assertJsonPath('data.1.brandIds', [7])
        ->assertJsonPath('data.1.products.0.id', $anuaProduct->id)
        ->assertJsonPath('data.1.products.0.nameEn', $anuaProduct->name_en);
});

test('a section with no products is left out', function () {
    Category::factory()->create(['id' => 19, 'name_ar' => 'واقي شمس للوجه']);
    Brand::factory()->create(['id' => 7, 'name_ar' => 'أنوا']);

    getJson('/api/app/home/sections')->assertOk()->assertExactJson(['data' => []]);
});

test('a category section covers its sub-categories', function () {
    $parent = Category::factory()->create(['id' => 16, 'name_ar' => 'مرطبات']);
    $child = Category::factory()->create(['id' => 903, 'parent_id' => $parent->id]);
    $product = Product::factory()->create();
    $product->categories()->attach($child->id);

    $section = getJson('/api/app/home/sections')->assertOk()->json('data.0');

    expect($section['key'])->toBe('bodyMoisturizers')
        ->and($section['categoryIds'])->toEqualCanonicalizing([$parent->id, $child->id])
        ->and($section['products'][0]['id'])->toBe($product->id);
});

test('a section is found by its Arabic name when the id no longer matches', function () {
    $root = Category::factory()->create(['id' => 901, 'name_ar' => 'العناية بالشعر']);
    $treatments = Category::factory()->create(['id' => 902, 'parent_id' => $root->id, 'name_ar' => 'علاجات']);
    $product = Product::factory()->create();
    $product->categories()->attach($treatments->id);

    $section = getJson('/api/app/home/sections')->assertOk()->json('data.0');

    expect($section['key'])->toBe('hairTreatments')
        ->and($section['categoryIds'])->toBe([$treatments->id]);
});

test('no more than six products come with a section', function () {
    $sun = Category::factory()->create(['id' => 19, 'name_ar' => 'واقي شمس للوجه']);
    Product::factory()->count(8)->create()->each(fn ($p) => $p->categories()->attach($sun->id));

    getJson('/api/app/home/sections')->assertOk()->assertJsonCount(6, 'data.0.products');
});
