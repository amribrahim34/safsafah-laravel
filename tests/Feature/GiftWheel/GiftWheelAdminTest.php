<?php

use App\Models\Admin;
use App\Models\GiftWheelPrize;
use App\Models\GiftWheelSpin;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('admin endpoints require an admin', function (string $method, string $uri) {
    $this->json($method, $uri)->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());
    $this->json($method, $uri)->assertForbidden();
})->with([
    ['GET', '/api/admin/gift-wheel/prizes'],
    ['POST', '/api/admin/gift-wheel/prizes'],
    ['PUT', '/api/admin/gift-wheel/prizes/1'],
    ['DELETE', '/api/admin/gift-wheel/prizes/1'],
    ['GET', '/api/admin/gift-wheel/spins'],
]);

test('an admin can list prizes with the active weight total', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $this->getJson('/api/admin/gift-wheel/prizes')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonPath('meta.total_active_weight', 100)
        ->assertJsonStructure(['data' => [['id', 'label_ar', 'label_en', 'type', 'value', 'weight', 'is_active', 'spins_count']]]);
});

test('an admin can create, update and delete a prize', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $id = $this->postJson('/api/admin/gift-wheel/prizes', [
        'label_ar' => 'خصم 50 جنيه',
        'label_en' => 'EGP 50 off',
        'type' => 'fixed',
        'value' => 50,
        'weight' => 5,
        'color' => '#237971',
    ])->assertCreated()->json('data.id');

    $this->putJson("/api/admin/gift-wheel/prizes/{$id}", ['type' => 'none', 'is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.type', 'none')
        ->assertJsonPath('data.value', null)
        ->assertJsonPath('data.is_active', false);

    $this->deleteJson("/api/admin/gift-wheel/prizes/{$id}")->assertNoContent();
    expect(GiftWheelPrize::find($id))->toBeNull();
});

test('prize validation rejects free shipping, missing values and percentages over 100', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    $base = ['label_ar' => 'x', 'label_en' => 'x', 'weight' => 1];

    $this->postJson('/api/admin/gift-wheel/prizes', $base + ['type' => 'free_shipping'])->assertJsonValidationErrors('type');
    $this->postJson('/api/admin/gift-wheel/prizes', $base + ['type' => 'percent'])->assertJsonValidationErrors('value');
    $this->postJson('/api/admin/gift-wheel/prizes', $base + ['type' => 'percent', 'value' => 150])->assertJsonValidationErrors('value');
    $this->postJson('/api/admin/gift-wheel/prizes', $base + ['type' => 'none'])->assertCreated();
});

test('deleting a prize keeps its spins and their snapshot', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    $spin = GiftWheelSpin::factory()->create();

    $this->deleteJson("/api/admin/gift-wheel/prizes/{$spin->gift_wheel_prize_id}")->assertNoContent();

    expect($spin->fresh()->gift_wheel_prize_id)->toBeNull()
        ->and($spin->fresh()->prize_label_en)->not->toBeEmpty();
});

test('an admin can filter spins and see totals', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    $used = PromoCode::factory()->create(['times_used' => 1, 'usage_limit' => 1]);
    $winner = GiftWheelSpin::factory()->create(['email' => 'winner@gmail.com', 'code' => $used->code, 'promo_code_id' => $used->id]);
    GiftWheelSpin::factory()->create(['email' => 'other@gmail.com']);
    GiftWheelSpin::factory()->create(['email' => 'old@gmail.com', 'created_at' => now()->subDays(40)]);

    $this->getJson('/api/admin/gift-wheel/spins')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('totals.spins', 3)
        ->assertJsonPath('totals.wins', 1)
        ->assertJsonPath('totals.codes_used', 1);

    $this->getJson('/api/admin/gift-wheel/spins?search=winner')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code_used', true);

    $this->getJson('/api/admin/gift-wheel/spins?from='.now()->subDays(7)->toDateString())
        ->assertJsonPath('totals.spins', 2);

    $this->getJson("/api/admin/gift-wheel/spins?prize_id={$winner->gift_wheel_prize_id}")
        ->assertJsonCount(1, 'data');
});

test('an admin can switch the wheel off from settings', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $this->putJson('/api/admin/settings', ['gift_wheel_enabled' => false])
        ->assertOk()
        ->assertJsonPath('data.gift_wheel_enabled', false);
});
