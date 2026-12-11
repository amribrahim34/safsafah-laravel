<?php

use App\Models\Admin;
use App\Models\Order;
use App\Models\OrderItem;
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

function orderWith(string $status, array $items): Order
{
    $order = Order::factory()->create(['status' => $status]);

    foreach ($items as $productId => $quantity) {
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $productId,
            'quantity' => $quantity,
            'unit_price' => 100,
            'total' => 100 * $quantity,
        ]);
    }

    return $order;
}

function priceFor(Supplier $supplier, Product $product, float $price, bool $available = true, $checkedAt = null): ProductSupplierPrice
{
    return ProductSupplierPrice::factory()->create([
        'supplier_id' => $supplier->id,
        'product_id' => $product->id,
        'price' => $price,
        'is_available' => $available,
        'last_checked_at' => $checkedAt,
    ]);
}

// ─── Pending orders ──────────────────────────────────────────────────────────

test('pending orders sourcing adds up quantities across orders that still need buying', function () {
    [$serum, $cream] = Product::factory()->count(2)->create();
    $supplier = Supplier::factory()->create();
    priceFor($supplier, $serum, 40);
    priceFor($supplier, $cream, 100);

    orderWith('PENDING', [$serum->id => 2, $cream->id => 1]);
    orderWith('CONFIRMED', [$serum->id => 3]);
    orderWith('PROCESSING', [$cream->id => 1]);

    $response = $this->getJson('/api/admin/pending-orders/sourcing')->assertOk();

    $response->assertJsonPath('data.statuses', ['PENDING', 'CONFIRMED', 'PROCESSING'])
        ->assertJsonPath('data.orders_count', 3)
        ->assertJsonPath('data.products_count', 2)
        ->assertJsonPath('data.total_quantity', 7);

    $plan = $response->json('data.suppliers.0');
    $lines = collect($plan['lines'])->keyBy('product.id');

    expect($lines[$serum->id]['quantity'])->toBe(5)
        ->and($lines[$serum->id]['total'])->toEqual(200)
        ->and($lines[$cream->id]['quantity'])->toBe(2)
        ->and($lines[$cream->id]['total'])->toEqual(200)
        ->and($plan['available_total'])->toEqual(400)
        ->and($plan['is_complete'])->toBeTrue();
});

test('orders that shipped finished or were dropped are ignored', function () {
    $product = Product::factory()->create();
    priceFor(Supplier::factory()->create(), $product, 40);

    foreach (['SHIPPED', 'COMPLETED', 'CANCELED', 'REFUNDED', 'FAILED', 'ON_HOLD'] as $status) {
        orderWith($status, [$product->id => 4]);
    }

    $this->getJson('/api/admin/pending-orders/sourcing')
        ->assertOk()
        ->assertJsonPath('data.orders_count', 0)
        ->assertJsonPath('data.products_count', 0)
        ->assertJsonCount(0, 'data.suppliers')
        ->assertJsonCount(0, 'data.unsourced_products');
});

test('unavailable products still show per supplier but stay out of its totals', function () {
    [$serum, $cream] = Product::factory()->count(2)->create();
    $supplier = Supplier::factory()->create();
    priceFor($supplier, $serum, 40, true, now()->subDay());
    priceFor($supplier, $cream, 100, false, now()->subDays(20));

    orderWith('PENDING', [$serum->id => 2, $cream->id => 3]);

    $plan = $this->getJson('/api/admin/pending-orders/sourcing')->assertOk()->json('data.suppliers.0');
    $lines = collect($plan['lines'])->keyBy('product.id');

    expect($plan['lines'])->toHaveCount(2)
        ->and($lines[$cream->id]['is_available'])->toBeFalse()
        ->and($lines[$cream->id]['total'])->toEqual(300)
        ->and($lines[$cream->id]['last_checked_at'])->not->toBeNull()
        ->and($plan['available_count'])->toBe(1)
        ->and($plan['unavailable_count'])->toBe(1)
        ->and($plan['available_total'])->toEqual(80)
        ->and($plan['all_total'])->toEqual(380)
        ->and($plan['is_complete'])->toBeFalse();
});

test('products nobody has in stock are listed as unsourced', function () {
    [$covered, $outEverywhere, $unknown] = Product::factory()->count(3)->create();
    $supplier = Supplier::factory()->create();
    priceFor($supplier, $covered, 40);
    priceFor($supplier, $outEverywhere, 90, false);

    orderWith('PENDING', [$covered->id => 1, $outEverywhere->id => 2, $unknown->id => 5]);

    $unsourced = collect($this->getJson('/api/admin/pending-orders/sourcing')->assertOk()->json('data.unsourced_products'))
        ->keyBy('product.id');

    expect($unsourced)->toHaveCount(2)
        ->and($unsourced->has($covered->id))->toBeFalse()
        ->and($unsourced[$outEverywhere->id]['quantity'])->toBe(2)
        ->and($unsourced[$outEverywhere->id]['carrying_suppliers_count'])->toBe(1)
        ->and($unsourced[$unknown->id]['quantity'])->toBe(5)
        ->and($unsourced[$unknown->id]['carrying_suppliers_count'])->toBe(0);
});

test('inactive suppliers are left out of sourcing', function () {
    $product = Product::factory()->create();
    priceFor(Supplier::factory()->inactive()->create(), $product, 40);
    orderWith('PENDING', [$product->id => 1]);

    $response = $this->getJson('/api/admin/pending-orders/sourcing')->assertOk();

    $response->assertJsonCount(0, 'data.suppliers');
    expect($response->json('data.unsourced_products'))->toHaveCount(1);
});

test('suppliers covering more of the demand come first', function () {
    [$a, $b] = Product::factory()->count(2)->create();
    $partial = Supplier::factory()->create(['name' => 'Partial']);
    $full = Supplier::factory()->create(['name' => 'Full']);
    priceFor($partial, $a, 10);
    priceFor($full, $a, 50);
    priceFor($full, $b, 50);

    orderWith('PENDING', [$a->id => 1, $b->id => 1]);

    $names = collect($this->getJson('/api/admin/pending-orders/sourcing')->json('data.suppliers'))
        ->pluck('supplier.name')->all();

    expect($names)->toBe(['Full', 'Partial']);
});

test('minimum order amount and quantity are checked against what is available', function () {
    $product = Product::factory()->create();
    $short = Supplier::factory()->create(['name' => 'Short', 'min_order_amount' => 500]);
    $enough = Supplier::factory()->create(['name' => 'Enough', 'min_order_amount' => 100, 'min_order_quantity' => 2]);
    priceFor($short, $product, 40);
    priceFor($enough, $product, 40);

    orderWith('PENDING', [$product->id => 3]);

    $plans = collect($this->getJson('/api/admin/pending-orders/sourcing')->json('data.suppliers'))->keyBy('supplier.name');

    expect($plans['Short']['meets_minimum_order'])->toBeFalse()
        ->and($plans['Enough']['meets_minimum_order'])->toBeTrue();
});

// ─── Single order ────────────────────────────────────────────────────────────

test('order availability shows which suppliers can fill the order and what it costs', function () {
    [$serum, $cream] = Product::factory()->count(2)->create();
    $all = Supplier::factory()->create(['name' => 'Has everything']);
    $some = Supplier::factory()->create(['name' => 'Has serum only']);
    priceFor($all, $serum, 40);
    priceFor($all, $cream, 100);
    priceFor($some, $serum, 30);

    $order = orderWith('PENDING', [$serum->id => 2, $cream->id => 1]);
    // A second pending order must not leak into this order's numbers.
    orderWith('PENDING', [$serum->id => 10]);

    $response = $this->getJson("/api/admin/orders/{$order->id}/supplier-availability")->assertOk();
    $plans = collect($response->json('data'))->keyBy('supplier.name');

    expect($response->json('data.0.supplier.name'))->toBe('Has everything')
        ->and($plans['Has everything']['is_complete'])->toBeTrue()
        ->and($plans['Has everything']['available_total'])->toEqual(180)
        ->and($plans['Has serum only']['is_complete'])->toBeFalse()
        ->and($plans['Has serum only']['available_count'])->toBe(1)
        ->and($plans['Has serum only']['required_count'])->toBe(2)
        ->and($plans['Has serum only']['available_total'])->toEqual(60);
});

test('order availability is empty when no supplier carries the products', function () {
    $order = orderWith('PENDING', [Product::factory()->create()->id => 1]);

    $this->getJson("/api/admin/orders/{$order->id}/supplier-availability")
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

test('order availability returns 404 for a missing order', function () {
    $this->getJson('/api/admin/orders/999/supplier-availability')->assertNotFound();
});
