<?php

use App\Models\PromoCode;
use App\Models\Admin;
use App\Models\Order;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('can list promo codes', function () {
    $admin = Admin::factory()->create();
    PromoCode::factory()->count(3)->create();

    Sanctum::actingAs($admin, ['*']);
    $response = $this->getJson('/api/admin/promo-codes');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'data' => [
                '*' => ['id', 'code', 'discount']
            ],
            'meta',
            'links'
        ]);
});

test('can create promo code', function () {
    $admin = Admin::factory()->create();
    $data = [
        'code' => 'NEWPROMO2025',
        'discount' => 10.5,
        'is_percent' => true,
        'active' => true
    ];

    Sanctum::actingAs($admin, ['*']);
    $response = $this->postJson('/api/admin/promo-codes', $data);

    $response->assertStatus(201)
        ->assertJsonFragment(['code' => 'NEWPROMO2025']);

    $this->assertDatabaseHas('promo_codes', ['code' => 'NEWPROMO2025']);
});

test('can show promo code', function () {
    $admin = Admin::factory()->create();
    $promoCode = PromoCode::factory()->create();

    Sanctum::actingAs($admin, ['*']);
    $response = $this->getJson("/api/admin/promo-codes/{$promoCode->id}");

    $response->assertStatus(200)
        ->assertJsonFragment([
            'id' => $promoCode->id,
            'code' => $promoCode->code,
        ]);
});

test('can update promo code', function () {
    $admin = Admin::factory()->create();
    $promoCode = PromoCode::factory()->create();

    $data = [
        'code' => 'UPDATEDPROMO',
        'discount' => 20,
        'is_percent' => false,
        'active' => true
    ];

    Sanctum::actingAs($admin, ['*']);
    $response = $this->putJson("/api/admin/promo-codes/{$promoCode->id}", $data);

    $response->assertStatus(200)
        ->assertJsonFragment(['code' => 'UPDATEDPROMO']);

    $this->assertDatabaseHas('promo_codes', ['code' => 'UPDATEDPROMO']);
});

test('can delete promo code', function () {
    $admin = Admin::factory()->create();
    $promoCode = PromoCode::factory()->create();

    Sanctum::actingAs($admin, ['*']);
    $response = $this->deleteJson("/api/admin/promo-codes/{$promoCode->id}");

    $response->assertStatus(204);

    $this->assertDatabaseMissing('promo_codes', ['id' => $promoCode->id]);
});

test('can list promo code orders with customer name and total sum across all pages', function () {
    $admin = Admin::factory()->create();
    $promoCode = PromoCode::factory()->create();
    $otherPromoCode = PromoCode::factory()->create();
    $customer = User::factory()->create(['name' => 'Sara Ahmed']);

    Order::factory()->create([
        'user_id' => $customer->id,
        'promo_code_id' => $promoCode->id,
        'status' => 'COMPLETED',
        'total' => 150.50,
    ]);
    Order::factory()->create([
        'user_id' => $customer->id,
        'promo_code_id' => $promoCode->id,
        'status' => 'PENDING',
        'total' => 249.50,
    ]);
    Order::factory()->create([
        'user_id' => $customer->id,
        'promo_code_id' => $otherPromoCode->id,
        'status' => 'COMPLETED',
        'total' => 999.00,
    ]);

    Sanctum::actingAs($admin, ['*']);

    $showResponse = $this->getJson("/api/admin/promo-codes/{$promoCode->id}");
    $showResponse->assertStatus(200)
        ->assertJsonPath('data.orders_count', 2)
        ->assertJsonPath('data.orders_total_sum', 400);

    $ordersResponse = $this->getJson("/api/admin/promo-codes/{$promoCode->id}/orders?per_page=1&page=1");
    $ordersResponse->assertStatus(200)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('orders_total_sum', 400)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.user.name', 'Sara Ahmed');
});

test('can deactivate a promo code without changing its code', function () {
    $admin = Admin::factory()->create();
    $promoCode = PromoCode::factory()->create(['code' => 'KEEPME', 'active' => true]);

    Sanctum::actingAs($admin, ['*']);
    $response = $this->putJson("/api/admin/promo-codes/{$promoCode->id}", [
        'code' => 'KEEPME',
        'discount' => $promoCode->discount,
        'is_percent' => $promoCode->is_percent,
        'active' => false,
    ]);

    $response->assertStatus(200)
        ->assertJsonPath('data.active', false);

    $this->assertDatabaseHas('promo_codes', ['id' => $promoCode->id, 'active' => false]);
});

test('cannot rename a promo code to one that is already taken', function () {
    $admin = Admin::factory()->create();
    PromoCode::factory()->create(['code' => 'TAKEN']);
    $promoCode = PromoCode::factory()->create(['code' => 'MINE']);

    Sanctum::actingAs($admin, ['*']);
    $response = $this->putJson("/api/admin/promo-codes/{$promoCode->id}", [
        'code' => 'TAKEN',
        'discount' => 10,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors('code');
});
