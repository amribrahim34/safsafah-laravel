<?php

use App\Enums\CollaboratorStatusEnum;
use App\Models\Collaborator;
use App\Models\CollaboratorCommission;
use App\Models\Order;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\User;

use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function promoPayload(Product $product, int $quantity = 1, ?string $code = null, string $mobile = '01077770001'): array
{
    return array_filter([
        'customerName' => 'Promo Guest',
        'customerMobile' => $mobile,
        'customerAddress' => 'Street 9, Maadi, Cairo',
        'paymentType' => 'CASH_ON_DELIVERY',
        'items' => [['product_id' => $product->id, 'quantity' => $quantity]],
        'promoCode' => $code,
    ]);
}

function guestPromo(array $attributes = []): PromoCode
{
    return PromoCode::create($attributes + [
        'code' => 'SARA10',
        'discount' => 10,
        'is_percent' => true,
        'active' => true,
        'times_used' => 0,
    ]);
}

test('the quote is what the order is then charged', function (int $quantity, float $discount, float $shipping, float $total) {
    $product = Product::factory()->create(['price' => 1099]);
    $code = guestPromo();

    postJson('/api/orders/guest/quote', [
        'promoCode' => 'sara10',
        'items' => [['product_id' => $product->id, 'quantity' => $quantity]],
    ])->assertOk()->assertJson(['code' => 'SARA10', 'discount' => $discount, 'shipping' => $shipping, 'total' => $total]);

    expect($code->fresh()->times_used)->toBe(0)->and(Order::count())->toBe(0);

    postJson('/api/orders/guest', promoPayload($product, $quantity, 'sara10'))
        ->assertCreated()
        ->assertJsonPath('order.total', fn ($value) => (float) $value === $total)
        ->assertJsonPath('order.discount', fn ($value) => (float) $value === $discount);

    expect(Order::sole()->promo_code_id)->toBe($code->id)
        ->and($code->fresh()->times_used)->toBe(1);
})->with([
    'one jar pays shipping' => [1, 109.9, 50.0, 1039.1],
    'two jars ship free' => [2, 219.8, 0.0, 1978.2],
]);

test('a code that cannot be used stops the order and says why under `code`', function (array $attributes, string $message) {
    $product = Product::factory()->create(['price' => 500]);
    if ($attributes !== []) {
        guestPromo($attributes);
    }

    foreach (['/api/orders/guest/quote', '/api/orders/guest'] as $url) {
        postJson($url, promoPayload($product, 1, 'SARA10'))
            ->assertStatus(422)
            ->assertJsonPath('errors.code.0', __($message, ['amount' => 1000]));
    }

    expect(Order::count())->toBe(0)->and(User::where('mobile', '01077770001')->exists())->toBeFalse();
})->with([
    'unknown' => [[], 'website/promo.unknown'],
    'switched off' => [['active' => false], 'website/promo.inactive'],
    'expired' => [['expiry_date' => '2020-01-01'], 'website/promo.expired'],
    'used up' => [['usage_limit' => 3, 'times_used' => 3], 'website/promo.used'],
    'below the minimum' => [['min_order_value' => 1000], 'website/promo.min_order'],
]);

test('a collaborator earns a commission on a guest order with their code', function () {
    $product = Product::factory()->create(['price' => 1000]);
    $collaborator = Collaborator::factory()->create([
        'status' => CollaboratorStatusEnum::ACTIVE->value,
        'commission_rate' => 10,
    ]);
    guestPromo(['collaborator_id' => $collaborator->id]);

    postJson('/api/orders/guest', promoPayload($product, 1, 'SARA10'))->assertCreated();

    $commission = CollaboratorCommission::sole();
    expect($commission->collaborator_id)->toBe($collaborator->id)
        ->and((float) $commission->commission_base)->toBe(900.0)
        ->and((float) $commission->amount)->toBe(90.0);
});

test('an order without a code is charged as before', function () {
    $product = Product::factory()->create(['price' => 300]);

    postJson('/api/orders/guest', promoPayload($product))->assertCreated();

    expect((float) Order::sole()->total)->toBe(350.0)->and(Order::sole()->promo_code_id)->toBeNull();
});

test('an order of exactly 2000 ships free, as the store says', function () {
    $product = Product::factory()->create(['price' => 1000]);

    postJson('/api/orders/guest', promoPayload($product, 2))->assertCreated();

    expect((float) Order::sole()->shipping)->toBe(0.0)->and((float) Order::sole()->total)->toBe(2000.0);
});

test('guessing codes through the quote is rate limited', function () {
    $product = Product::factory()->create(['price' => 300]);
    $body = ['promoCode' => 'NOPE', 'items' => [['product_id' => $product->id, 'quantity' => 1]]];

    foreach (range(1, 15) as $_) {
        postJson('/api/orders/guest/quote', $body)->assertStatus(422);
    }

    postJson('/api/orders/guest/quote', $body)->assertStatus(429);
});
