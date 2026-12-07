<?php

use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

test('user can create an order', function () {
    $user = User::factory()->create();
    $cart = \App\Models\Cart::factory()->create(['user_id' => $user->id]);
    \App\Models\CartItem::factory()->create(['cart_id' => $cart->id]);

    $response = $this->actingAs($user)->postJson('/api/app/orders', [
        'customerName' => 'Test User',
        'customerAddress' => '123 Test St',
        'customerMobile' => '01010101010',
        'paymentType' => 'CASH_ON_DELIVERY',
    ]);

    $response->assertCreated()
        ->assertJsonStructure([
            'data' => [
                'id',
                'total',
                'status',
                'items',
            ]
        ]);
});

test('user can list paginated orders', function () {
    $user = User::factory()->create();
    Order::factory()->count(3)->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->getJson('/api/app/orders/paginated?page=0&size=2&status=PENDING');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'total',
                    'status',
                ]
            ]
        ]);
});

test('user can create an order using a saved addressId without customerAddress', function () {
    $user = User::factory()->create();
    $savedAddress = Address::factory()->create([
        'user_id' => $user->id,
        'details' => 'Saved App Street 7',
    ]);
    $cart = \App\Models\Cart::factory()->create(['user_id' => $user->id]);
    \App\Models\CartItem::factory()->create(['cart_id' => $cart->id]);

    $response = $this->actingAs($user)->postJson('/api/app/orders', [
        'addressId' => $savedAddress->id,
        'customerName' => 'Test User',
        'customerMobile' => '01010101010',
        'paymentType' => 'CASH_ON_DELIVERY',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.address.id', $savedAddress->id);

    $this->assertDatabaseHas('orders', [
        'id' => $response->json('data.id'),
        'user_id' => $user->id,
        'address_id' => $savedAddress->id,
    ]);
    expect(Address::where('user_id', $user->id)->count())->toBe(1);
});

test('guest can create an app order without interruption', function () {
    $product = \App\Models\Product::factory()->create(['price' => 150]);

    $response = postJson('/api/app/orders/guest', [
        'customerName' => 'App Guest',
        'customerMobile' => '01077776666',
        'customerAddress' => 'App Guest Address 9',
        'paymentType' => 'CASH_ON_DELIVERY',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonStructure([
            'user' => ['id', 'name', 'mobile'],
            'order' => ['id', 'total', 'address', 'items'],
            'token',
        ]);
});
