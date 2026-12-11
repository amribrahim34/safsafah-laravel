<?php

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function guestPayload(Product $product, string $mobile): array
{
    return [
        'customerName' => 'Guest User',
        'customerMobile' => $mobile,
        'customerAddress' => 'Guest Street 10, Giza',
        'paymentType' => 'CASH_ON_DELIVERY',
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ];
}

test('a new guest account gets a random password, not a shared default', function () {
    $product = Product::factory()->create(['price' => 250]);

    postJson('/api/orders/guest', guestPayload($product, '01011110001'))->assertCreated();
    postJson('/api/orders/guest', guestPayload($product, '01011110002'))->assertCreated();

    $first = User::where('mobile', '01011110001')->firstOrFail();
    $second = User::where('mobile', '01011110002')->firstOrFail();

    expect(Hash::check('safsafah123', $first->password))->toBeFalse()
        ->and(Hash::check('safsafah123', $second->password))->toBeFalse()
        ->and($first->password)->not->toBe($second->password);
});

test('the same mobile number is limited to 5 guest orders a minute', function () {
    $product = Product::factory()->create(['price' => 250]);

    foreach (range(1, 5) as $_) {
        postJson('/api/orders/guest', guestPayload($product, '01022220001'))->assertCreated();
    }

    postJson('/api/orders/guest', guestPayload($product, '01022220001'))
        ->assertStatus(429)
        ->assertJsonStructure(['message']);
});

test('the limit follows the number however it is written', function () {
    $product = Product::factory()->create(['price' => 250]);

    foreach (['01033330001', '+201033330001', '00201033330001', '٠١٠٣٣٣٣٠٠٠١', '01033330001'] as $mobile) {
        postJson('/api/orders/guest', guestPayload($product, $mobile))->assertCreated();
    }

    postJson('/api/orders/guest', guestPayload($product, '+20 103 333 0001'))->assertStatus(429);
});

test('another number is not affected by the limit', function () {
    $product = Product::factory()->create(['price' => 250]);

    foreach (range(1, 5) as $_) {
        postJson('/api/orders/guest', guestPayload($product, '01044440001'))->assertCreated();
    }
    postJson('/api/orders/guest', guestPayload($product, '01044440001'))->assertStatus(429);

    postJson('/api/orders/guest', guestPayload($product, '01044440002'))->assertCreated();
});

test('the mobile app endpoint shares the same limit', function () {
    $product = Product::factory()->create(['price' => 250]);

    foreach (range(1, 5) as $_) {
        postJson('/api/app/orders/guest', guestPayload($product, '01055550001'))->assertCreated();
    }

    postJson('/api/orders/guest', guestPayload($product, '01055550001'))->assertStatus(429);
});

test('other endpoints are not throttled by the guest order limiter', function () {
    foreach (range(1, 8) as $_) {
        // Same route family, different endpoint: must never be answered with 429 by this limiter.
        expect(postJson('/api/login', ['mobile' => '01066660001', 'password' => 'x'])->getStatusCode())->not->toBe(429);
    }
});
