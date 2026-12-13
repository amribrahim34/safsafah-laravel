<?php

use App\Enums\PointsRuleNameEnum;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\PointsConfig;
use App\Models\PointsTransaction;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Admin\OrderService as AdminOrderService;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Same values as PointsConfigSeeder: 1 point per EGP, 1 point = 0.10 EGP, 100 points minimum.
    foreach ([
        PointsRuleNameEnum::PURCHASE_RATIO->value => 1.0,
        PointsRuleNameEnum::POINTS_TO_CURRENCY_RATIO->value => 0.10,
        PointsRuleNameEnum::MIN_POINTS_TO_REDEEM->value => 100,
    ] as $rule => $value) {
        PointsConfig::create(['rule_name' => $rule, 'rule_value' => $value, 'is_active' => true]);
    }
});

function pointsCartFor(User $user, float $price, int $qty = 1, ?PromoCode $promo = null): Cart
{
    $product = Product::factory()->create(['price' => $price, 'discount' => null]);
    $cart = Cart::factory()->create(['user_id' => $user->id, 'promo_code_id' => $promo?->id]);
    CartItem::factory()->create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => $qty]);

    return $cart;
}

function placeOrder($test, User $user, array $extra = [], string $prefix = '/api')
{
    return $test->actingAs($user)->postJson("$prefix/orders", array_merge([
        'customerName' => 'Test User',
        'customerAddress' => '123 Test St',
        'customerMobile' => '01010101010',
        'paymentType' => 'CASH_ON_DELIVERY',
    ], $extra));
}

function setStatus(int $orderId, string $status): void
{
    app(AdminOrderService::class)->updateOrderStatus($orderId, $status);
}

// ---------------------------------------------------------------- earning

test('placing an order gives no points until it is completed', function () {
    $user = User::factory()->create(['points' => 0]);
    pointsCartFor($user, 300);

    $orderId = placeOrder($this, $user)->assertCreated()->json('data.id');

    expect($user->fresh()->points)->toBe(0);

    setStatus($orderId, 'CONFIRMED');
    setStatus($orderId, 'SHIPPED');
    expect($user->fresh()->points)->toBe(0);

    setStatus($orderId, 'COMPLETED');
    // 300 EGP of products, shipping (50) not counted.
    expect($user->fresh()->points)->toBe(300);
});

test('completing an order twice awards points once', function () {
    $user = User::factory()->create(['points' => 0]);
    $order = Order::factory()->create(['user_id' => $user->id, 'subtotal' => 250, 'discount' => 0, 'shipping' => 50, 'total' => 300]);

    setStatus($order->id, 'COMPLETED');
    setStatus($order->id, 'SHIPPED');
    setStatus($order->id, 'COMPLETED');

    expect($user->fresh()->points)->toBe(250)
        ->and(PointsTransaction::where('reference_id', $order->id)->where('transaction_type', 'PURCHASE')->count())->toBe(1);
});

test('points are earned on what was paid after promo discount, rounded down', function () {
    $user = User::factory()->create(['points' => 0]);
    $order = Order::factory()->create(['user_id' => $user->id, 'subtotal' => 199.99, 'discount' => 20.5, 'shipping' => 50, 'total' => 229.49]);

    setStatus($order->id, 'COMPLETED');

    expect($user->fresh()->points)->toBe(179);
});

test('a refunded order takes its points back', function () {
    $user = User::factory()->create(['points' => 0]);
    $order = Order::factory()->create(['user_id' => $user->id, 'subtotal' => 400, 'discount' => 0, 'shipping' => 0, 'total' => 400]);

    setStatus($order->id, 'COMPLETED');
    expect($user->fresh()->points)->toBe(400);

    setStatus($order->id, 'REFUNDED');
    expect($user->fresh()->points)->toBe(0);

    // A second void status does not take them twice.
    setStatus($order->id, 'CANCELED');
    expect($user->fresh()->points)->toBe(0);
});

test('taking points back never makes the balance negative', function () {
    $user = User::factory()->create(['points' => 0]);
    $order = Order::factory()->create(['user_id' => $user->id, 'subtotal' => 400, 'discount' => 0, 'shipping' => 0, 'total' => 400]);
    setStatus($order->id, 'COMPLETED');
    $user->forceFill(['points' => 100])->save(); // spent 300 meanwhile

    setStatus($order->id, 'REFUNDED');

    expect($user->fresh()->points)->toBe(0);
});

test('points given at order creation by the old code are taken back on cancel and not given twice', function () {
    $user = User::factory()->create(['points' => 330]);
    $order = Order::factory()->create(['user_id' => $user->id, 'subtotal' => 280, 'discount' => 0, 'shipping' => 50, 'total' => 330]);
    PointsTransaction::create([
        'user_id' => $user->id, 'points' => 330, 'transaction_type' => 'PURCHASE',
        'source' => 'ORDER', 'reference_id' => $order->id, 'description' => 'legacy',
    ]);

    setStatus($order->id, 'COMPLETED');
    expect($user->fresh()->points)->toBe(330);

    $other = Order::factory()->create(['user_id' => $user->id, 'subtotal' => 100, 'discount' => 0, 'shipping' => 50, 'total' => 150]);
    PointsTransaction::create([
        'user_id' => $user->id, 'points' => 150, 'transaction_type' => 'PURCHASE',
        'source' => 'ORDER', 'reference_id' => $other->id, 'description' => 'legacy',
    ]);
    $user->increment('points', 150);

    $this->actingAs($user)->postJson("/api/orders/{$other->id}/cancel")->assertOk();
    expect($user->fresh()->points)->toBe(330);
});

test('a customer canceling their own order keeps no points', function () {
    $user = User::factory()->create(['points' => 0]);
    pointsCartFor($user, 500);
    $orderId = placeOrder($this, $user)->json('data.id');

    $this->actingAs($user)->postJson("/api/orders/{$orderId}/cancel")->assertOk();

    expect($user->fresh()->points)->toBe(0);
});

// ---------------------------------------------------------------- spending

test('points are spent at checkout and taken off the total exactly once', function () {
    $user = User::factory()->create(['points' => 1500]);
    pointsCartFor($user, 300); // total 350 with shipping

    $res = placeOrder($this, $user, ['usePoints' => true])->assertCreated();

    // Up to 300 EGP of products / 0.10 = 3000 points, user has 1500 -> 150 EGP off.
    $res->assertJsonPath('data.pointsRedeemed', 1500)
        ->assertJsonPath('data.pointsDiscount', 150);
    expect((float) $res->json('data.total'))->toBe(200.0)
        ->and($user->fresh()->points)->toBe(0)
        ->and(PointsTransaction::where('reference_id', $res->json('data.id'))->where('transaction_type', 'REDEMPTION')->sum('points'))->toEqual(-1500);

    $order = Order::with('payment')->find($res->json('data.id'));
    expect((float) $order->payment->amount)->toBe(200.0);
});

test('points cannot cover more than the products, shipping is still paid', function () {
    $user = User::factory()->create(['points' => 10000]);
    pointsCartFor($user, 300);

    $res = placeOrder($this, $user, ['usePoints' => true])->assertCreated();

    $res->assertJsonPath('data.pointsRedeemed', 3000);
    expect((float) $res->json('data.total'))->toBe(50.0)
        ->and($user->fresh()->points)->toBe(7000);
});

test('a chosen number of points can be spent', function () {
    $user = User::factory()->create(['points' => 1000]);
    pointsCartFor($user, 300);

    $res = placeOrder($this, $user, ['pointsToRedeem' => 250])->assertCreated();

    $res->assertJsonPath('data.pointsRedeemed', 250);
    expect((float) $res->json('data.total'))->toBe(325.0)
        ->and($user->fresh()->points)->toBe(750);
});

test('points cannot be used together with a promo or gift wheel code', function (string $prefix) {
    $user = User::factory()->create(['points' => 5000]);
    $promo = PromoCode::factory()->create([
        'code' => 'WHEEL10', 'discount' => 10, 'is_percent' => true, 'active' => true,
        'expiry_date' => now()->addDay(), 'usage_limit' => null, 'times_used' => 0,
        'min_order_value' => null, 'max_discount_amount' => null,
    ]);
    pointsCartFor($user, 300, 1, $promo);

    $this->actingAs($user)->getJson("$prefix/points")->assertOk()
        ->assertJsonPath('data.cart.canRedeem', false)
        ->assertJsonPath('data.cart.maxDiscount', 0)
        ->assertJsonPath('data.cart.blockedBy', 'promo_code');

    placeOrder($this, $user, ['usePoints' => true], $prefix)->assertStatus(400)
        ->assertJsonPath('message', __('messages.points_not_with_promo'));

    expect($user->fresh()->points)->toBe(5000)->and(Order::count())->toBe(0);

    // The order still goes through with the code alone.
    placeOrder($this, $user, [], $prefix)->assertCreated()->assertJsonPath('data.pointsRedeemed', 0);
})->with(['/api', '/api/app']);

test('points cannot be used when a product in the cart is discounted', function () {
    $user = User::factory()->create(['points' => 5000]);
    $cart = pointsCartFor($user, 300);
    $onSale = Product::factory()->create([
        'price' => 200, 'discount' => 20,
        'discount_starts_at' => now()->subDay(), 'discount_ends_at' => now()->addDay(),
    ]);
    CartItem::factory()->create(['cart_id' => $cart->id, 'product_id' => $onSale->id, 'quantity' => 1]);

    $this->actingAs($user)->getJson('/api/points')->assertOk()
        ->assertJsonPath('data.cart.canRedeem', false)
        ->assertJsonPath('data.cart.blockedBy', 'discounted_product');

    placeOrder($this, $user, ['pointsToRedeem' => 200])->assertStatus(400)
        ->assertJsonPath('message', __('messages.points_not_with_discount'));

    expect($user->fresh()->points)->toBe(5000)->and(Order::count())->toBe(0);
});

test('a product discount that has ended does not block points', function () {
    $user = User::factory()->create(['points' => 1000]);
    $cart = pointsCartFor($user, 300);
    $cart->items->first()->product->update([
        'discount' => 20,
        'discount_starts_at' => now()->subWeek(), 'discount_ends_at' => now()->subDay(),
    ]);

    $this->actingAs($user)->getJson('/api/points')->assertOk()
        ->assertJsonPath('data.cart.canRedeem', true)
        ->assertJsonPath('data.cart.blockedBy', null);

    placeOrder($this, $user, ['usePoints' => true])->assertCreated()
        ->assertJsonPath('data.pointsRedeemed', 1000);
});

test('below the minimum the order is refused and nothing is taken', function () {
    $user = User::factory()->create(['points' => 99]);
    pointsCartFor($user, 300);

    placeOrder($this, $user, ['usePoints' => true])->assertStatus(400);

    expect($user->fresh()->points)->toBe(99)
        ->and(Order::count())->toBe(0);
});

test('asking for more points than the balance is refused', function () {
    $user = User::factory()->create(['points' => 200]);
    pointsCartFor($user, 300);

    placeOrder($this, $user, ['pointsToRedeem' => 500])->assertStatus(400);

    expect($user->fresh()->points)->toBe(200)->and(Order::count())->toBe(0);
});

test('without usePoints nothing is spent', function () {
    $user = User::factory()->create(['points' => 1000]);
    pointsCartFor($user, 300);

    $res = placeOrder($this, $user)->assertCreated();

    $res->assertJsonPath('data.pointsRedeemed', 0);
    expect($user->fresh()->points)->toBe(1000);
});

test('canceling an order gives the spent points back once', function () {
    $user = User::factory()->create(['points' => 1000]);
    pointsCartFor($user, 300);
    $orderId = placeOrder($this, $user, ['usePoints' => true])->json('data.id');
    expect($user->fresh()->points)->toBe(0);

    $this->actingAs($user)->postJson("/api/orders/{$orderId}/cancel")->assertOk();
    expect($user->fresh()->points)->toBe(1000);

    setStatus($orderId, 'FAILED');
    expect($user->fresh()->points)->toBe(1000);
});

test('a completed order that used points earns only on what was paid in money', function () {
    $user = User::factory()->create(['points' => 1000]);
    pointsCartFor($user, 300);
    $orderId = placeOrder($this, $user, ['usePoints' => true])->json('data.id');

    setStatus($orderId, 'COMPLETED');

    // 300 products - 100 EGP of points = 200 paid -> 200 points.
    expect($user->fresh()->points)->toBe(200);
});

test('the mobile app endpoint spends points the same way', function () {
    $user = User::factory()->create(['points' => 1000]);
    pointsCartFor($user, 300);

    $res = placeOrder($this, $user, ['usePoints' => true], '/api/app')->assertCreated();

    $res->assertJsonPath('data.pointsRedeemed', 1000);
    expect($user->fresh()->points)->toBe(0);
});

// ---------------------------------------------------------------- showing

test('profile shows the real points balance on website and app', function () {
    $user = User::factory()->create(['points' => 420]);

    $this->actingAs($user)->getJson('/api/profile')->assertOk()->assertJsonPath('data.points', 420);
    $this->actingAs($user)->getJson('/api/app/profile')->assertOk()->assertJsonPath('data.points', 420);
});

test('points summary shows balance, value and what the cart allows', function () {
    $user = User::factory()->create(['points' => 1500]);
    pointsCartFor($user, 120);

    foreach (['/api/points', '/api/app/points'] as $url) {
        $this->actingAs($user)->getJson($url)->assertOk()
            ->assertJsonPath('data.balance', 1500)
            ->assertJsonPath('data.balanceValue', 150)
            ->assertJsonPath('data.minPointsToRedeem', 100)
            ->assertJsonPath('data.cart.maxRedeemablePoints', 1200)
            ->assertJsonPath('data.cart.maxDiscount', 120)
            ->assertJsonPath('data.cart.canRedeem', true);
    }
});

test('points summary needs sign-in', function () {
    $this->getJson('/api/points')->assertUnauthorized();
});
