<?php

use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductSupplierPrice;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('lists a product prices with in stock first then cheapest first', function () {
    $product = Product::factory()->create();
    $cheapOut = Supplier::factory()->create(['name' => 'Cheap but out']);
    $mid = Supplier::factory()->create(['name' => 'Mid']);
    $low = Supplier::factory()->create(['name' => 'Low']);

    ProductSupplierPrice::factory()->unavailable()->create(['product_id' => $product->id, 'supplier_id' => $cheapOut->id, 'price' => 10]);
    ProductSupplierPrice::factory()->create(['product_id' => $product->id, 'supplier_id' => $mid->id, 'price' => 80]);
    ProductSupplierPrice::factory()->create(['product_id' => $product->id, 'supplier_id' => $low->id, 'price' => 60]);

    $response = $this->getJson("/api/admin/products/{$product->id}/supplier-prices")->assertOk();

    expect(collect($response->json('data'))->pluck('supplier.name')->all())
        ->toBe(['Low', 'Mid', 'Cheap but out']);
    $response->assertJsonStructure(['data' => [['id', 'price', 'is_available', 'last_checked_at', 'supplier' => ['id', 'name']]]]);
});

test('returns 404 for prices of a missing product', function () {
    $this->getJson('/api/admin/products/999/supplier-prices')->assertNotFound();
});

test('can add a supplier price and it is stamped as checked now', function () {
    Carbon::setTestNow('2026-12-11 10:00:00');
    $product = Product::factory()->create();
    $supplier = Supplier::factory()->create();

    $this->postJson("/api/admin/products/{$product->id}/supplier-prices", [
        'supplier_id' => $supplier->id,
        'price' => 125.5,
    ])->assertCreated()
        ->assertJsonPath('data.price', 125.5)
        ->assertJsonPath('data.is_available', true)
        ->assertJsonPath('data.supplier.id', $supplier->id);

    $price = ProductSupplierPrice::firstOrFail();
    expect($price->last_checked_at->toDateTimeString())->toBe('2026-12-11 10:00:00');
});

test('a supplier can only have one price per product', function () {
    $product = Product::factory()->create();
    $supplier = Supplier::factory()->create();
    ProductSupplierPrice::factory()->create(['product_id' => $product->id, 'supplier_id' => $supplier->id]);

    $this->postJson("/api/admin/products/{$product->id}/supplier-prices", [
        'supplier_id' => $supplier->id,
        'price' => 50,
    ])->assertUnprocessable()->assertJsonValidationErrors(['supplier_id']);

    // The same supplier may price a different product.
    $other = Product::factory()->create();
    $this->postJson("/api/admin/products/{$other->id}/supplier-prices", [
        'supplier_id' => $supplier->id,
        'price' => 50,
    ])->assertCreated();
});

test('price must be a non negative number and supplier must exist', function () {
    $product = Product::factory()->create();

    $this->postJson("/api/admin/products/{$product->id}/supplier-prices", [
        'supplier_id' => 999,
        'price' => -1,
    ])->assertUnprocessable()->assertJsonValidationErrors(['supplier_id', 'price']);
});

test('updating a price moves the last checked time', function () {
    Carbon::setTestNow('2026-12-11 10:00:00');
    $price = ProductSupplierPrice::factory()->create(['last_checked_at' => '2026-12-01 09:00:00']);

    $this->putJson("/api/admin/supplier-prices/{$price->id}", [
        'price' => 99,
        'is_available' => false,
    ])->assertOk()
        ->assertJsonPath('data.price', 99)
        ->assertJsonPath('data.is_available', false);

    $price->refresh();
    expect($price->price)->toBe(99.0)
        ->and($price->is_available)->toBeFalse()
        ->and($price->last_checked_at->toDateTimeString())->toBe('2026-12-11 10:00:00');
});

test('marking a price as checked keeps its price and availability', function () {
    Carbon::setTestNow('2026-12-11 10:00:00');
    $price = ProductSupplierPrice::factory()->unavailable()->create([
        'price' => 70,
        'last_checked_at' => '2026-11-01 09:00:00',
    ]);

    $this->postJson("/api/admin/supplier-prices/{$price->id}/check")->assertOk();

    $price->refresh();
    expect($price->price)->toBe(70.0)
        ->and($price->is_available)->toBeFalse()
        ->and($price->last_checked_at->toDateTimeString())->toBe('2026-12-11 10:00:00');
});

test('can delete a supplier price', function () {
    $price = ProductSupplierPrice::factory()->create();

    $this->deleteJson("/api/admin/supplier-prices/{$price->id}")->assertNoContent();

    $this->assertDatabaseMissing('product_supplier_prices', ['id' => $price->id]);
});

test('deleting a supplier or a product removes its prices', function () {
    $price = ProductSupplierPrice::factory()->create();
    $other = ProductSupplierPrice::factory()->create();

    $price->supplier->delete();
    $other->product->delete();

    expect(ProductSupplierPrice::count())->toBe(0);
});
