<?php

use App\Models\Product;
use App\Models\Admin;
use Laravel\Sanctum\Sanctum;
use App\Models\Category;
use App\Models\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('can list products', function () {
    $admin = Admin::factory()->create();
    // Ensure factories exist for relations
    $category = Category::factory()->create();
    $brand = Brand::factory()->create();
    
    Product::factory()->count(3)->create([
        'category_id' => $category->id,
        'brand_id' => $brand->id
    ]);

    Sanctum::actingAs($admin, ['*']);
    $response = $this->getJson('/api/admin/products');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'data' => [
                '*' => ['id', 'name_ar', 'name_en', 'price']
            ],
            'meta',
            'links'
        ]);
});

test('can create product', function () {
    $admin = Admin::factory()->create();
    $category = Category::factory()->create();
    $brand = Brand::factory()->create();

    $data = [
        'name_ar' => 'Test Product AR',
        'name_en' => 'Test Product EN',
        'price' => 100.50,
        'category_id' => $category->id,
        'brand_id' => $brand->id,
        // Optional fields
        'description_ar' => 'Desc AR',
        'description_en' => 'Desc EN',
    ];

    Sanctum::actingAs($admin, ['*']);
    $response = $this->postJson('/api/admin/products', $data);

    $response->assertStatus(201)
        ->assertJsonFragment(['name_en' => 'Test Product EN']);

    $this->assertDatabaseHas('products', ['name_en' => 'Test Product EN']);
});

test('can show product', function () {
    $admin = Admin::factory()->create();
    $category = Category::factory()->create();
    $brand = Brand::factory()->create();
    
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'brand_id' => $brand->id
    ]);

    Sanctum::actingAs($admin, ['*']);
    $response = $this->getJson("/api/admin/products/{$product->id}");

    $response->assertStatus(200)
        ->assertJsonFragment([
            'id' => $product->id,
            'name_ar' => $product->name_ar,
        ]);
});

test('can update product', function () {
    $admin = Admin::factory()->create();
    $category = Category::factory()->create();
    $brand = Brand::factory()->create();
    
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'brand_id' => $brand->id
    ]);

    $data = [
        'name_ar' => 'Updated Product AR',
        'name_en' => 'Updated Product EN',
        'price' => 150.00,
        'category_id' => $category->id,
        'brand_id' => $brand->id,
    ];

    Sanctum::actingAs($admin, ['*']);
    $response = $this->putJson("/api/admin/products/{$product->id}", $data);

    $response->assertStatus(200)
        ->assertJsonFragment(['name_en' => 'Updated Product EN']);

    $this->assertDatabaseHas('products', ['name_en' => 'Updated Product EN']);
});

test('can delete product', function () {
    $admin = Admin::factory()->create();
    $category = Category::factory()->create();
    $brand = Brand::factory()->create();
    
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'brand_id' => $brand->id
    ]);

    Sanctum::actingAs($admin, ['*']);
    $response = $this->deleteJson("/api/admin/products/{$product->id}");

    $response->assertStatus(204);

    $this->assertDatabaseMissing('products', ['id' => $product->id]);
});

test('products are available by default and the admin sees it', function () {
    $admin = Admin::factory()->create();
    $product = Product::factory()->create();

    Sanctum::actingAs($admin, ['*']);

    $this->getJson("/api/admin/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('data.is_available', true);
});

test('admin can mark a product unavailable and available again', function () {
    $admin = Admin::factory()->create();
    $category = Category::factory()->create();
    $product = Product::factory()->create();

    $payload = [
        'name_ar' => $product->name_ar,
        'name_en' => $product->name_en,
        'price' => $product->price,
        'category_ids' => [$category->id],
        'brand_id' => $product->brand_id,
    ];

    Sanctum::actingAs($admin, ['*']);

    $this->putJson("/api/admin/products/{$product->id}", [...$payload, 'is_available' => false])
        ->assertOk()
        ->assertJsonPath('data.is_available', false);
    expect($product->fresh()->is_available)->toBeFalse();

    // Omitting the field must not flip it back.
    $this->putJson("/api/admin/products/{$product->id}", $payload)
        ->assertOk()
        ->assertJsonPath('data.is_available', false);

    $this->putJson("/api/admin/products/{$product->id}", [...$payload, 'is_available' => '1'])
        ->assertOk()
        ->assertJsonPath('data.is_available', true);
});

test('admin can filter products by availability', function () {
    $admin = Admin::factory()->create();
    $available = Product::factory()->create();
    $unavailable = Product::factory()->create(['is_available' => false]);

    Sanctum::actingAs($admin, ['*']);

    $ids = fn (string $query) => collect($this->getJson("/api/admin/products{$query}")->assertOk()->json('data'))->pluck('id')->all();

    expect($ids('?is_available=0'))->toBe([$unavailable->id])
        ->and($ids('?is_available=1'))->toBe([$available->id])
        ->and($ids(''))->toHaveCount(2);
});
