<?php

use App\Models\Admin;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
});

test('suppliers endpoints require an admin', function () {
    $this->app['auth']->forgetGuards();

    $this->getJson('/api/admin/suppliers')->assertUnauthorized();
});

test('can list and search suppliers', function () {
    Supplier::factory()->create(['name' => 'Nile Cosmetics']);
    Supplier::factory()->create(['name' => 'Delta Wholesale']);

    $this->getJson('/api/admin/suppliers')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data' => [['id', 'name', 'is_active', 'product_prices_count']], 'meta', 'links']);

    $this->getJson('/api/admin/suppliers?search=Nile')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonFragment(['name' => 'Nile Cosmetics']);
});

test('can create a supplier with all contact details', function () {
    $payload = [
        'name' => 'Nile Cosmetics',
        'website_url' => 'https://nile.example.com',
        'facebook_url' => 'https://facebook.com/nile',
        'instagram_url' => 'https://instagram.com/nile',
        'tiktok_url' => 'https://tiktok.com/@nile',
        'telegram_url' => 'https://t.me/nile_prices',
        'sales_phone' => '01012345678',
        'min_order_amount' => 5000,
        'min_order_quantity' => 20,
        'notes' => 'Pays on delivery',
    ];

    $this->postJson('/api/admin/suppliers', $payload)
        ->assertCreated()
        ->assertJsonFragment(['name' => 'Nile Cosmetics', 'telegram_url' => 'https://t.me/nile_prices'])
        ->assertJsonPath('data.min_order_amount', 5000)
        ->assertJsonPath('data.min_order_quantity', 20)
        ->assertJsonPath('data.is_active', true);

    $this->assertDatabaseHas('suppliers', ['name' => 'Nile Cosmetics', 'sales_phone' => '01012345678']);
});

test('supplier name is required and unique and links must be urls', function () {
    Supplier::factory()->create(['name' => 'Nile Cosmetics']);

    $this->postJson('/api/admin/suppliers', ['name' => 'Nile Cosmetics', 'website_url' => 'not a url'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'website_url']);

    $this->postJson('/api/admin/suppliers', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

test('can show a supplier with its price count', function () {
    $supplier = Supplier::factory()->create();

    $this->getJson("/api/admin/suppliers/{$supplier->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $supplier->id)
        ->assertJsonPath('data.product_prices_count', 0);
});

test('can update a supplier and keep its own name', function () {
    $supplier = Supplier::factory()->create(['name' => 'Nile Cosmetics']);

    $this->putJson("/api/admin/suppliers/{$supplier->id}", [
        'name' => 'Nile Cosmetics',
        'min_order_amount' => 1500,
        'is_active' => false,
    ])->assertOk()
        ->assertJsonPath('data.min_order_amount', 1500)
        ->assertJsonPath('data.is_active', false);

    $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'is_active' => false]);
});

test('cannot rename a supplier to another supplier name', function () {
    Supplier::factory()->create(['name' => 'Delta Wholesale']);
    $supplier = Supplier::factory()->create(['name' => 'Nile Cosmetics']);

    $this->putJson("/api/admin/suppliers/{$supplier->id}", ['name' => 'Delta Wholesale'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

test('can delete a supplier', function () {
    $supplier = Supplier::factory()->create();

    $this->deleteJson("/api/admin/suppliers/{$supplier->id}")->assertNoContent();

    $this->assertDatabaseMissing('suppliers', ['id' => $supplier->id]);
});

test('select endpoint returns every supplier sorted by name', function () {
    Supplier::factory()->create(['name' => 'Zed']);
    Supplier::factory()->inactive()->create(['name' => 'Alpha']);

    $this->getJson('/api/admin/suppliers/select')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Alpha')
        ->assertJsonPath('data.0.is_active', false)
        ->assertJsonPath('data.1.name', 'Zed');
});
