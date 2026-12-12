<?php

use App\Enums\OrderStatusEnum;
use App\Models\Order;
use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function createOrdersInStatuses(User $user): void
{
    foreach ([
        OrderStatusEnum::PENDING,
        OrderStatusEnum::CONFIRMED,
        OrderStatusEnum::SHIPPED,
        OrderStatusEnum::COMPLETED,
        OrderStatusEnum::CANCELED,
        OrderStatusEnum::REFUNDED,
    ] as $status) {
        Order::factory()->create(['user_id' => $user->id, 'status' => $status->value]);
    }
}

test('paginated orders are filtered by one status', function (string $prefix) {
    $user = User::factory()->create();
    createOrdersInStatuses($user);

    $response = $this->actingAs($user)->getJson("/api/{$prefix}orders/paginated?page=1&size=10&status=SHIPPED");

    $response->assertOk();
    expect(collect($response->json('data'))->pluck('status')->all())->toBe(['SHIPPED']);
    expect($response->json('meta.total'))->toBe(1);
})->with(['website' => '', 'app' => 'app/']);

test('paginated orders accept a comma separated list of statuses', function () {
    $user = User::factory()->create();
    createOrdersInStatuses($user);

    $response = $this->actingAs($user)->getJson('/api/orders/paginated?status=PENDING,CONFIRMED');

    $response->assertOk();
    expect(collect($response->json('data'))->pluck('status')->sort()->values()->all())->toBe(['CONFIRMED', 'PENDING']);
});

test('the old CANCELLED spelling still finds canceled orders', function () {
    $user = User::factory()->create();
    createOrdersInStatuses($user);

    $response = $this->actingAs($user)->getJson('/api/orders/paginated?status=CANCELLED');

    expect(collect($response->json('data'))->pluck('status')->all())->toBe(['CANCELED']);
});

test('no status or an unknown status lists every order of the user only', function () {
    $user = User::factory()->create();
    createOrdersInStatuses($user);
    Order::factory()->create(['user_id' => User::factory()->create()->id, 'status' => 'PENDING']);

    $this->actingAs($user)->getJson('/api/orders/paginated')->assertJsonPath('meta.total', 6);
    $this->actingAs($user)->getJson('/api/orders/paginated?status=NOPE')->assertJsonPath('meta.total', 6);
});

test('paginated orders return counts per status for the tabs', function () {
    $user = User::factory()->create();
    createOrdersInStatuses($user);
    Order::factory()->create(['user_id' => $user->id, 'status' => 'PENDING']);

    $response = $this->actingAs($user)->getJson('/api/orders/paginated?status=SHIPPED');

    $response->assertJsonPath('status_counts.PENDING', 2)
        ->assertJsonPath('status_counts.SHIPPED', 1)
        ->assertJsonPath('status_counts.COMPLETED', 1)
        ->assertJsonPath('status_counts.ON_HOLD', 0);
});
