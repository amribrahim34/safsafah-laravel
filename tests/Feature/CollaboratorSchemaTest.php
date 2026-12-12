<?php

use App\Enums\CollaboratorCommissionStatusEnum;
use App\Enums\CollaboratorStatusEnum;
use App\Models\Collaborator;
use App\Models\CollaboratorCommission;
use App\Models\CollaboratorPayout;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('a new collaborator starts pending with the default commission rate', function () {
    $collaborator = Collaborator::create(['user_id' => User::factory()->create()->id])->fresh();

    expect($collaborator->status)->toBe(CollaboratorStatusEnum::PENDING->value)
        ->and($collaborator->commission_rate)->toBe(10.0)
        ->and($collaborator->user->collaborator->is($collaborator))->toBeTrue();
});

test('a user can only be a collaborator once', function () {
    $user = User::factory()->create();
    Collaborator::factory()->create(['user_id' => $user->id]);

    Collaborator::factory()->create(['user_id' => $user->id]);
})->throws(QueryException::class);

test('a promo code is optionally linked to a collaborator who can own several', function () {
    $collaborator = Collaborator::factory()->create();
    $plain = PromoCode::factory()->create();
    $codes = PromoCode::factory()->count(2)->create(['collaborator_id' => $collaborator->id]);

    expect($plain->fresh()->collaborator)->toBeNull()
        ->and($collaborator->promoCodes->pluck('id')->all())->toEqualCanonicalizing($codes->pluck('id')->all());
});

test('deleting a collaborator keeps their promo codes as plain codes', function () {
    $collaborator = Collaborator::factory()->create();
    $code = PromoCode::factory()->create(['collaborator_id' => $collaborator->id]);

    $collaborator->delete();

    expect($code->fresh()->collaborator_id)->toBeNull();
});

test('an order has at most one commission, which starts pending', function () {
    $collaborator = Collaborator::factory()->create();
    $order = Order::factory()->create();

    $commission = CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id,
        'order_id' => $order->id,
    ])->fresh();

    expect($commission->status)->toBe(CollaboratorCommissionStatusEnum::PENDING->value)
        ->and($order->collaboratorCommission->is($commission))->toBeTrue();

    expect(fn () => CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id,
        'order_id' => $order->id,
    ]))->toThrow(QueryException::class);
});

test('a payout settles several commissions and reports what is still owed', function () {
    $collaborator = Collaborator::factory()->create();
    $payout = CollaboratorPayout::factory()->create(['collaborator_id' => $collaborator->id, 'amount' => 150]);

    CollaboratorCommission::factory()->count(2)->create([
        'collaborator_id' => $collaborator->id,
        'amount' => 75,
        'status' => CollaboratorCommissionStatusEnum::PAID->value,
        'payout_id' => $payout->id,
    ]);
    CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id,
        'amount' => 40,
        'status' => CollaboratorCommissionStatusEnum::APPROVED->value,
    ]);
    CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id,
        'amount' => 99,
        'status' => CollaboratorCommissionStatusEnum::PENDING->value,
    ]);

    expect($payout->commissions)->toHaveCount(2)
        ->and((float) Collaborator::withBalanceOwed()->find($collaborator->id)->balance_owed)->toBe(40.0);
});

test('a paid payout cannot be deleted while commissions point at it', function () {
    $payout = CollaboratorPayout::factory()->create();
    CollaboratorCommission::factory()->create(['payout_id' => $payout->id, 'collaborator_id' => $payout->collaborator_id]);

    $payout->delete();
})->throws(QueryException::class);

test('deleting an order removes its commission', function () {
    $commission = CollaboratorCommission::factory()->create();

    $commission->order->delete();

    expect(CollaboratorCommission::count())->toBe(0);
});

test('the collaborator migrations roll back cleanly', function () {
    // Roll back the collaborator migrations and any added after them, so newer migrations don't break this.
    $step = DB::table('migrations')->where('migration', '>=', '2026_12_11_000004_create_collaborators_table')->count();
    $this->artisan('migrate:rollback', ['--step' => $step])->assertSuccessful();

    expect(Schema::hasTable('collaborators'))->toBeFalse()
        ->and(Schema::hasTable('collaborator_payouts'))->toBeFalse()
        ->and(Schema::hasTable('collaborator_commissions'))->toBeFalse()
        ->and(Schema::hasColumn('promo_codes', 'collaborator_id'))->toBeFalse();
});
