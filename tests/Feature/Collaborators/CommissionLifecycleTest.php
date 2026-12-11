<?php

use App\Enums\CollaboratorCommissionStatusEnum as CommissionStatus;
use App\Enums\CollaboratorStatusEnum;
use App\Enums\OrderStatusEnum;
use App\Models\Collaborator;
use App\Models\CollaboratorCommission;
use App\Models\Order;
use App\Models\PromoCode;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function orderWithCode(PromoCode $code, array $attributes = []): Order
{
    return Order::factory()->create(array_merge([
        'promo_code_id' => $code->id,
        'subtotal' => 1000,
        'discount' => 100,
        'shipping' => 50,
        'status' => OrderStatusEnum::PENDING->value,
    ], $attributes));
}

test('an order placed with a collaborator code records a pending commission on the discounted amount', function () {
    $collaborator = Collaborator::factory()->create(['commission_rate' => 10]);
    $code = PromoCode::factory()->create(['collaborator_id' => $collaborator->id]);

    $order = orderWithCode($code);
    $commission = $order->collaboratorCommission;

    expect($commission)->not->toBeNull()
        ->and($commission->collaborator_id)->toBe($collaborator->id)
        ->and($commission->promo_code_id)->toBe($code->id)
        ->and($commission->commission_base)->toBe(900.0)   // 1000 - 100, shipping excluded
        ->and($commission->commission_rate)->toBe(10.0)
        ->and($commission->amount)->toBe(90.0)
        ->and($commission->status)->toBe(CommissionStatus::PENDING->value)
        ->and($commission->approved_at)->toBeNull();
});

test('orders without a code, or with a code that has no collaborator, earn nothing', function () {
    orderWithCode(PromoCode::factory()->create());
    Order::factory()->create(['promo_code_id' => null]);

    expect(CollaboratorCommission::count())->toBe(0);
});

test('only active collaborators earn commissions', function (string $status) {
    $collaborator = Collaborator::factory()->create(['status' => $status]);
    orderWithCode(PromoCode::factory()->create(['collaborator_id' => $collaborator->id]));

    expect(CollaboratorCommission::count())->toBe(0);
})->with([
    CollaboratorStatusEnum::PENDING->value,
    CollaboratorStatusEnum::SUSPENDED->value,
    CollaboratorStatusEnum::REJECTED->value,
]);

test('the commission only counts once the order is delivered', function () {
    $code = PromoCode::factory()->create(['collaborator_id' => Collaborator::factory()->create()->id]);
    $order = orderWithCode($code);

    foreach ([OrderStatusEnum::CONFIRMED, OrderStatusEnum::PROCESSING, OrderStatusEnum::SHIPPED, OrderStatusEnum::ON_HOLD] as $status) {
        $order->update(['status' => $status->value]);
        expect($order->collaboratorCommission->fresh()->status)->toBe(CommissionStatus::PENDING->value);
    }

    $order->update(['status' => OrderStatusEnum::COMPLETED->value]);
    $commission = $order->collaboratorCommission->fresh();

    expect($commission->status)->toBe(CommissionStatus::APPROVED->value)
        ->and($commission->approved_at)->not->toBeNull();
});

test('canceled, refunded and failed orders cancel the commission', function (OrderStatusEnum $status) {
    $code = PromoCode::factory()->create(['collaborator_id' => Collaborator::factory()->create()->id]);
    $order = orderWithCode($code);

    $order->update(['status' => $status->value]);

    expect($order->collaboratorCommission->fresh()->status)->toBe(CommissionStatus::CANCELLED->value);
})->with([OrderStatusEnum::CANCELED, OrderStatusEnum::REFUNDED, OrderStatusEnum::FAILED]);

test('a delivered order that is later reversed stops counting', function () {
    $code = PromoCode::factory()->create(['collaborator_id' => Collaborator::factory()->create()->id]);
    $order = orderWithCode($code);

    $order->update(['status' => OrderStatusEnum::COMPLETED->value]);
    $order->update(['status' => OrderStatusEnum::REFUNDED->value]);

    $commission = $order->collaboratorCommission->fresh();
    expect($commission->status)->toBe(CommissionStatus::CANCELLED->value)
        ->and($commission->approved_at)->toBeNull();
});

test('a paid commission is never changed by later order updates', function () {
    $code = PromoCode::factory()->create(['collaborator_id' => Collaborator::factory()->create()->id]);
    $order = orderWithCode($code);
    $order->update(['status' => OrderStatusEnum::COMPLETED->value]);
    $order->collaboratorCommission->update(['status' => CommissionStatus::PAID->value]);

    $order->update(['status' => OrderStatusEnum::REFUNDED->value]);

    expect($order->collaboratorCommission->fresh()->status)->toBe(CommissionStatus::PAID->value);
});

test('the commission keeps the rate it was earned at', function () {
    $collaborator = Collaborator::factory()->create(['commission_rate' => 10]);
    $order = orderWithCode(PromoCode::factory()->create(['collaborator_id' => $collaborator->id]));

    $collaborator->update(['commission_rate' => 25]);
    $order->update(['status' => OrderStatusEnum::COMPLETED->value]);

    expect($order->collaboratorCommission->fresh()->commission_rate)->toBe(10.0)
        ->and($order->collaboratorCommission->fresh()->amount)->toBe(90.0);
});
