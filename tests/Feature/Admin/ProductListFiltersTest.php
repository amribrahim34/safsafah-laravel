<?php

use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductSupplierPrice;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
});

function listedProductIds(string $query): array
{
    return collect(test()->getJson('/api/admin/products?'.$query)->assertOk()->json('data'))
        ->pluck('id')->sort()->values()->all();
}

test('no_suppliers lists only products without any supplier price', function () {
    $withSupplier = Product::factory()->create();
    $withUnavailableSupplier = Product::factory()->create();
    $without = Product::factory()->create();

    ProductSupplierPrice::factory()->create(['product_id' => $withSupplier->id, 'supplier_id' => Supplier::factory()->create()->id]);
    ProductSupplierPrice::factory()->unavailable()->create(['product_id' => $withUnavailableSupplier->id, 'supplier_id' => Supplier::factory()->create()->id]);

    expect(listedProductIds('no_suppliers=1'))->toBe([$without->id]);
    expect(listedProductIds('no_suppliers=0'))->toHaveCount(3);
});

test('no_gtin lists only products with an empty or missing gtin', function () {
    $withGtin = Product::factory()->create(['gtin' => '4006381333931']);
    $nullGtin = Product::factory()->create(['gtin' => null]);
    $emptyGtin = Product::factory()->create(['gtin' => '']);

    expect(listedProductIds('no_gtin=1'))->toBe(collect([$nullGtin->id, $emptyGtin->id])->sort()->values()->all());
});

test('on_sale lists only products with a running discount', function () {
    $onSale = Product::factory()->create([
        'discount' => 10,
        'discount_starts_at' => now()->subDay(),
        'discount_ends_at' => now()->addDay(),
    ]);
    Product::factory()->create(['discount' => null, 'discount_starts_at' => null, 'discount_ends_at' => null]);
    Product::factory()->create([
        'discount' => 10,
        'discount_starts_at' => now()->subDays(10),
        'discount_ends_at' => now()->subDays(5),
    ]);

    expect(listedProductIds('on_sale=1'))->toBe([$onSale->id]);
});

test('filters combine with availability', function () {
    $match = Product::factory()->create(['is_available' => false]);
    Product::factory()->create(['is_available' => true]);
    $hasSupplier = Product::factory()->create(['is_available' => false]);
    ProductSupplierPrice::factory()->create(['product_id' => $hasSupplier->id, 'supplier_id' => Supplier::factory()->create()->id]);

    expect(listedProductIds('no_suppliers=1&is_available=0'))->toBe([$match->id]);
});
