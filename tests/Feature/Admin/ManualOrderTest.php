<?php

use App\Events\OrderCreated;
use App\Models\Address;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Sanctum::actingAs(Admin::factory()->create());
    $this->product = Product::factory()->create(['price' => 500]);
});

function manualOrder(Product $product, array $overrides = []): array
{
    return $overrides + [
        'mobile' => '+20 101 234 5678',
        'name' => 'WhatsApp Customer',
        'address' => 'Street 9, Maadi, Cairo',
        'payment_method' => 'CASH_ON_DELIVERY',
        'items' => [['product_id' => $product->id, 'quantity' => 2]],
    ];
}

function manualCode(array $attributes = []): PromoCode
{
    return PromoCode::create($attributes + [
        'code' => 'SARA10', 'discount' => 10, 'is_percent' => true, 'active' => true, 'times_used' => 0,
    ]);
}

test('creates a pending order with its items, payment and customer', function () {
    postJson('/api/admin/orders', manualOrder($this->product))->assertCreated();

    $order = Order::sole();
    expect($order->status)->toBe('PENDING')
        ->and((float) $order->subtotal)->toBe(1000.0)
        ->and((float) $order->shipping)->toBe(50.0)
        ->and((float) $order->total)->toBe(1050.0)
        ->and($order->recipient_phone)->toBe('01012345678')
        ->and($order->user->mobile)->toBe('01012345678')
        ->and($order->address->details)->toBe('Street 9, Maadi, Cairo')
        ->and($order->items->sole()->quantity)->toBe(2)
        ->and($order->payment->payment_method)->toBe('CASH_ON_DELIVERY')
        ->and($order->payment->payment_status)->toBe('PENDING')
        ->and((float) $order->payment->amount)->toBe(1050.0);
});

test('applies the edited shipping and manual discount', function () {
    $payload = manualOrder($this->product, ['shipping' => 0, 'manual_discount' => 100]);

    postJson('/api/admin/orders/quote', $payload)->assertOk()->assertExactJson([
        'subtotal' => 1000, 'discount' => 0, 'manual_discount' => 100,
        'shipping' => 0, 'default_shipping' => 50, 'total' => 900,
    ]);
    expect(Order::count())->toBe(0)->and(User::count())->toBe(0);

    postJson('/api/admin/orders', $payload)->assertCreated();

    expect((float) Order::sole()->total)->toBe(900.0)
        ->and((float) Order::sole()->discount)->toBe(100.0)
        ->and((float) Order::sole()->shipping)->toBe(0.0);
});

test('applies a promo code and counts its use', function () {
    $code = manualCode();

    postJson('/api/admin/orders', manualOrder($this->product, ['promo_code' => 'sara10']))->assertCreated();

    expect((float) Order::sole()->discount)->toBe(100.0)
        ->and((float) Order::sole()->total)->toBe(950.0)
        ->and(Order::sole()->promo_code_id)->toBe($code->id)
        ->and($code->fresh()->times_used)->toBe(1);
});

test('reuses an account saved with the country code', function () {
    $user = User::factory()->create(['mobile' => '+201012345678', 'name' => 'Original Name']);

    postJson('/api/admin/orders', manualOrder($this->product))->assertCreated();

    expect(User::count())->toBe(1)
        ->and(Order::sole()->user_id)->toBe($user->id)
        ->and($user->fresh()->name)->toBe('Original Name');
});

test('uses a saved address', function () {
    $user = User::factory()->create(['mobile' => '01012345678']);
    $address = Address::create(['user_id' => $user->id, 'name' => 'Home', 'details' => 'Old Street']);

    postJson('/api/admin/orders', manualOrder($this->product, ['name' => 'Home', 'address_id' => $address->id, 'address' => null]))
        ->assertCreated();

    expect(Order::sole()->address_id)->toBe($address->id)->and(Address::count())->toBe(1);
});

test("refuses another customer's address", function () {
    $other = User::factory()->create(['mobile' => '01199999999']);
    $address = Address::create(['user_id' => $other->id, 'name' => 'Home', 'details' => 'Old Street']);

    postJson('/api/admin/orders', manualOrder($this->product, ['address_id' => $address->id]))
        ->assertJsonValidationErrors('address_id');

    expect(Order::count())->toBe(0);
});

test('refuses a discount bigger than the order', function () {
    postJson('/api/admin/orders', manualOrder($this->product, ['manual_discount' => 2000]))
        ->assertJsonValidationErrors('manual_discount');

    expect(Order::count())->toBe(0)->and(User::count())->toBe(0);
});

test('refuses a number that is not an Egyptian mobile', function () {
    postJson('/api/admin/orders', manualOrder($this->product, ['mobile' => '12345']))
        ->assertJsonValidationErrors('mobile');
});

test('merges repeated products', function () {
    $line = ['product_id' => $this->product->id, 'quantity' => 1];

    postJson('/api/admin/orders', manualOrder($this->product, ['items' => [$line, $line]]))->assertCreated();

    expect(Order::sole()->items->sole()->quantity)->toBe(2);
});

test('creates nothing for an unusable promo code', function () {
    manualCode(['active' => false]);

    postJson('/api/admin/orders', manualOrder($this->product, ['promo_code' => 'SARA10']))->assertUnprocessable();

    expect(Order::count())->toBe(0)->and(User::count())->toBe(0);
});

test('dispatches OrderCreated once', function () {
    Event::fake([OrderCreated::class]);

    postJson('/api/admin/orders', manualOrder($this->product))->assertCreated();

    Event::assertDispatchedTimes(OrderCreated::class, 1);
});

test('looks up a customer by any mobile form', function () {
    $user = User::factory()->create(['mobile' => '01012345678']);
    Address::create(['user_id' => $user->id, 'name' => 'Home', 'details' => 'Old Street']);

    getJson('/api/admin/orders/customer?mobile='.urlencode('+20 101 234 5678'))
        ->assertOk()
        ->assertJsonPath('mobile', '01012345678')
        ->assertJsonPath('customer.id', $user->id)
        ->assertJsonPath('customer.addresses.0.details', 'Old Street');

    getJson('/api/admin/orders/customer?mobile=01099999999')->assertOk()->assertJsonPath('customer', null);
});

test('is closed to customers', function () {
    Sanctum::actingAs(User::factory()->create());

    postJson('/api/admin/orders', manualOrder($this->product))->assertForbidden();
    getJson('/api/admin/orders/customer?mobile=01012345678')->assertForbidden();

    expect(Order::count())->toBe(0);
});

test('keeps a different recipient name on a saved address without rewriting it', function () {
    $user = User::factory()->create(['mobile' => '01012345678']);
    $saved = Address::create(['user_id' => $user->id, 'name' => 'Mona', 'details' => 'Old Street', 'notes' => 'Ring twice']);

    postJson('/api/admin/orders', manualOrder($this->product, ['name' => 'Her Sister', 'address_id' => $saved->id]))
        ->assertCreated();

    $used = Order::sole()->address;
    expect($used->name)->toBe('Her Sister')
        ->and($used->details)->toBe('Old Street')
        ->and($used->notes)->toBe('Ring twice')
        // Earlier orders still point at the saved row, so it stays as it was.
        ->and($saved->fresh()->name)->toBe('Mona');
});
