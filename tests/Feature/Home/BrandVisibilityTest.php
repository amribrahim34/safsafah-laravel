<?php

use App\Models\Brand;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

function brandWithProduct(array $attributes): Brand
{
    $brand = Brand::factory()->create($attributes);
    Product::factory()->create(['brand_id' => $brand->id]);

    return $brand;
}

test('inactive brands are left out of the filters, the brands list and the home page', function (string $url) {
    $shown = brandWithProduct(['name_en' => 'Shown']);
    brandWithProduct(['name_en' => 'Hidden', 'is_active' => false]);

    getJson($url)->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $shown->id);
})->with(['/api/filters/brands', '/api/brands', '/api/home/brands']);

test('an inactive brand keeps its own page and its products', function () {
    $hidden = brandWithProduct(['name_en' => 'Hidden', 'slug' => 'hidden', 'is_active' => false]);

    getJson('/api/brands/hidden')->assertOk()
        ->assertJsonPath('data.brand.id', $hidden->id)
        ->assertJsonPath('data.total', 1);
});

test('the brand page says whether the brand may be indexed', function () {
    brandWithProduct(['slug' => 'open']);
    brandWithProduct(['slug' => 'private', 'is_indexable' => false]);

    getJson('/api/brands/open')->assertJsonPath('data.brand.isIndexable', true);
    getJson('/api/brands/private')->assertJsonPath('data.brand.isIndexable', false);
});
