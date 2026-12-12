<?php

use App\Models\Admin;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
});

test('admin orders list returns only the given user orders when user_id is sent', function () {
    $customer = User::factory()->create();
    $other = User::factory()->create();

    $mine = Order::factory()->count(2)->create(['user_id' => $customer->id]);
    Order::factory()->count(3)->create(['user_id' => $other->id]);

    $response = $this->getJson("/api/admin/orders?user_id={$customer->id}")->assertOk();

    expect(collect($response->json('data'))->pluck('id')->sort()->values()->all())
        ->toBe($mine->pluck('id')->sort()->values()->all());
    expect($response->json('meta.total'))->toBe(2);
});

test('admin orders list without user_id still returns every order', function () {
    Order::factory()->count(3)->create();

    $this->getJson('/api/admin/orders')->assertOk()->assertJsonPath('meta.total', 3);
});
