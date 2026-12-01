<?php

use App\Models\ActiveIngredient;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\SkinConcern;
use App\Models\SkinType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function makeProductWithRelations(): array
{
    $brand = Brand::factory()->create();
    $category = Category::factory()->create();
    $skinType = SkinType::factory()->create();
    $activeIngredient = ActiveIngredient::factory()->create();
    $skinConcern = SkinConcern::factory()->create();

    $product = Product::factory()->create([
        'brand_id' => $brand->id,
    ]);
    $product->categories()->sync([$category->id]);
    $product->skinTypes()->sync([$skinType->id]);
    $product->activeIngredients()->sync([$activeIngredient->id]);
    $product->skinConcerns()->sync([$skinConcern->id]);

    return compact('product', 'brand', 'category', 'skinType', 'activeIngredient', 'skinConcern');
}

function baseUpdatePayload(Brand $brand, Category $category, array $overrides = []): array
{
    return array_merge([
        'name_ar' => 'منتج محدث',
        'name_en' => 'Updated Product',
        'price' => 199.99,
        'brand_id' => $brand->id,
        'category_ids' => [$category->id],
    ], $overrides);
}

test('updating a product with _present markers clears all chip relations and reading it back returns empty arrays', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    ['product' => $product, 'brand' => $brand, 'category' => $category] = makeProductWithRelations();

    $payload = baseUpdatePayload($brand, $category, [
        '_method' => 'PUT',
        'skin_types_present' => '1',
        'active_ingredients_present' => '1',
        'skin_concerns_present' => '1',
    ]);

    $this->post("/api/admin/products/{$product->id}", $payload, [
        'Accept' => 'application/json',
    ])
        ->assertOk()
        ->assertJsonPath('data.skin_types', [])
        ->assertJsonPath('data.active_ingredients', [])
        ->assertJsonPath('data.skin_concerns', []);

    $this->getJson("/api/admin/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('data.skin_types', [])
        ->assertJsonPath('data.active_ingredients', [])
        ->assertJsonPath('data.skin_concerns', []);

    expect($product->fresh()->skinTypes)->toHaveCount(0)
        ->and($product->fresh()->activeIngredients)->toHaveCount(0)
        ->and($product->fresh()->skinConcerns)->toHaveCount(0);
});

test('updating a product with empty arrays or null relation keys clears them', function (mixed $emptyValue) {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    ['product' => $product, 'brand' => $brand, 'category' => $category] = makeProductWithRelations();

    $payload = baseUpdatePayload($brand, $category, [
        'skin_types' => $emptyValue,
        'active_ingredients' => $emptyValue,
        'skin_concerns' => $emptyValue,
    ]);

    $this->putJson("/api/admin/products/{$product->id}", $payload)
        ->assertOk()
        ->assertJsonPath('data.skin_types', [])
        ->assertJsonPath('data.active_ingredients', [])
        ->assertJsonPath('data.skin_concerns', []);
})->with([
    'empty array' => [[]],
    'null' => [null],
]);

test('updating a product without relation keys or _present markers leaves existing relations unchanged', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    [
        'product' => $product,
        'brand' => $brand,
        'category' => $category,
        'skinType' => $skinType,
        'activeIngredient' => $activeIngredient,
        'skinConcern' => $skinConcern,
    ] = makeProductWithRelations();

    $payload = baseUpdatePayload($brand, $category);

    $this->putJson("/api/admin/products/{$product->id}", $payload)
        ->assertOk()
        ->assertJsonCount(1, 'data.skin_types')
        ->assertJsonCount(1, 'data.active_ingredients')
        ->assertJsonCount(1, 'data.skin_concerns');

    expect($product->fresh()->skinTypes->pluck('id')->all())->toBe([$skinType->id])
        ->and($product->fresh()->activeIngredients->pluck('id')->all())->toBe([$activeIngredient->id])
        ->and($product->fresh()->skinConcerns->pluck('id')->all())->toBe([$skinConcern->id]);
});

test('updating a product with only one _present marker clears only that relation', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    [
        'product' => $product,
        'brand' => $brand,
        'category' => $category,
        'activeIngredient' => $activeIngredient,
        'skinConcern' => $skinConcern,
    ] = makeProductWithRelations();

    $payload = baseUpdatePayload($brand, $category, [
        'skin_types_present' => '1',
    ]);

    $this->putJson("/api/admin/products/{$product->id}", $payload)
        ->assertOk()
        ->assertJsonPath('data.skin_types', [])
        ->assertJsonCount(1, 'data.active_ingredients')
        ->assertJsonCount(1, 'data.skin_concerns');

    expect($product->fresh()->skinTypes)->toHaveCount(0)
        ->and($product->fresh()->activeIngredients->pluck('id')->all())->toBe([$activeIngredient->id])
        ->and($product->fresh()->skinConcerns->pluck('id')->all())->toBe([$skinConcern->id]);
});

test('updating a product with non-array relation value still fails validation', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    ['product' => $product, 'brand' => $brand, 'category' => $category] = makeProductWithRelations();

    $payload = baseUpdatePayload($brand, $category, [
        'skin_types' => 'invalid',
    ]);

    $this->putJson("/api/admin/products/{$product->id}", $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['skin_types']);
});
