<?php

use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function promo(array $attributes = []): PromoCode
{
    return PromoCode::create($attributes + [
        'code' => 'TEST10',
        'discount' => 10,
        'is_percent' => true,
        'usage_limit' => 1,
        'times_used' => 0,
        'active' => true,
    ]);
}

test('a shopper can take the promo code off the cart', function (string $prefix) {
    Sanctum::actingAs(User::factory()->create(), ['*']);
    promo();

    $this->postJson("{$prefix}/cart/promo-code", ['code' => 'TEST10'])
        ->assertSuccessful()
        ->assertJsonPath('data.promoCode', 'TEST10');

    $this->deleteJson("{$prefix}/cart/promo-code")
        ->assertOk()
        ->assertJsonPath('data.promoCode', null)
        ->assertJsonPath('data.discountAmount', 0);
})->with(['/api', '/api/app']);

test('a code that cannot be used says why, in the shopper language', function (array $attributes, string $key) {
    Sanctum::actingAs(User::factory()->create(), ['*']);
    promo($attributes);

    $this->postJson('/api/app/cart/promo-code', ['code' => 'TEST10'], ['Accept-Language' => 'ar'])
        ->assertStatus(422)
        ->assertJsonPath('message', trans("website/promo.{$key}", [], 'ar'));
})->with([
    'used' => [['times_used' => 1], 'used'],
    'expired' => [['expiry_date' => '2020-01-01'], 'expired'],
    'inactive' => [['active' => false], 'inactive'],
]);
