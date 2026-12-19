<?php

use App\Enums\CollaboratorCommissionStatusEnum as CommissionStatus;
use App\Enums\CollaboratorStatusEnum;
use App\Enums\OrderStatusEnum;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Collaborator;
use App\Models\CollaboratorCommission;
use App\Models\CollaboratorPayout;
use App\Models\Order;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the collaborator endpoints need a signed-in user', function () {
    $this->getJson('/api/collaborator')->assertUnauthorized();
    $this->postJson('/api/collaborator/apply', [])->assertUnauthorized();
});

test('someone who has not applied gets no profile', function () {
    $this->actingAs(User::factory()->create())
        ->getJson('/api/collaborator')
        ->assertOk()
        ->assertExactJson(['data' => null]);
});

test('a user can apply and starts as pending', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/collaborator/apply', [
        'instagram_url' => 'https://instagram.com/nour',
        'requested_code' => 'nour10',
        'payout_method' => 'Vodafone Cash',
        'payout_details' => '01012345678',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'PENDING')
        ->assertJsonPath('data.requestedCode', 'NOUR10')
        ->assertJsonPath('data.promoCodes', []);

    expect($user->fresh()->collaborator)->not->toBeNull();
});

test('an application needs at least one social account and a free, well-formed code', function () {
    PromoCode::factory()->create(['code' => 'TAKEN']);
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/collaborator/apply', [])
        ->assertUnprocessable()->assertJsonValidationErrors('instagram_url');

    $this->actingAs($user)->postJson('/api/collaborator/apply', ['tiktok_url' => 'https://tiktok.com/@a', 'requested_code' => 'taken'])
        ->assertUnprocessable()->assertJsonValidationErrors('requested_code');

    $this->actingAs($user)->postJson('/api/collaborator/apply', ['tiktok_url' => 'https://tiktok.com/@a', 'requested_code' => 'no spaces!'])
        ->assertUnprocessable()->assertJsonValidationErrors('requested_code');

    $this->actingAs($user)->postJson('/api/collaborator/apply', ['tiktok_url' => 'not a url'])
        ->assertUnprocessable()->assertJsonValidationErrors('tiktok_url');
});

test('an applicant cannot apply twice, but a rejected one can try again', function () {
    $user = User::factory()->create();
    $collaborator = Collaborator::factory()->pending()->create(['user_id' => $user->id]);
    $payload = ['instagram_url' => 'https://instagram.com/nour'];

    // Each request loads the user afresh, as in production.
    $this->actingAs($user->fresh())->postJson('/api/collaborator/apply', $payload)->assertStatus(409);

    $collaborator->update(['status' => CollaboratorStatusEnum::ACTIVE->value]);
    $this->actingAs($user->fresh())->postJson('/api/collaborator/apply', $payload)->assertStatus(409);

    $collaborator->update(['status' => CollaboratorStatusEnum::REJECTED->value]);
    $this->actingAs($user->fresh())->postJson('/api/collaborator/apply', $payload)
        ->assertCreated()->assertJsonPath('data.status', 'PENDING');

    expect(Collaborator::count())->toBe(1);
});

test('a collaborator sees their code, their rate and only delivered orders as earnings', function () {
    $collaborator = Collaborator::factory()->create(['commission_rate' => 12.5]);
    $code = PromoCode::factory()->create(['code' => 'NOUR10', 'collaborator_id' => $collaborator->id]);

    $delivered = Order::factory()->create(['promo_code_id' => $code->id, 'subtotal' => 1000, 'discount' => 0]);
    $delivered->update(['status' => OrderStatusEnum::COMPLETED->value]);
    $shipped = Order::factory()->create(['promo_code_id' => $code->id, 'subtotal' => 400, 'discount' => 0]);
    $shipped->update(['status' => OrderStatusEnum::SHIPPED->value]);
    $canceled = Order::factory()->create(['promo_code_id' => $code->id, 'subtotal' => 400, 'discount' => 0]);
    $canceled->update(['status' => OrderStatusEnum::CANCELED->value]);

    $this->actingAs($collaborator->user)->getJson('/api/collaborator')
        ->assertOk()
        ->assertJsonPath('data.commissionRate', 12.5)
        ->assertJsonPath('data.promoCodes.0.code', 'NOUR10')
        ->assertJsonPath('stats.monthDeliveredOrders', 1)
        ->assertJsonPath('stats.monthEarned', 125)      // 12.5% of 1000, shipped order not counted
        ->assertJsonPath('stats.balanceOwed', 125)
        ->assertJsonPath('stats.totalPaid', 0)
        ->assertJsonPath('stats.pendingOrders', 1);
});

test('earnings are counted in the month the order was delivered', function () {
    $collaborator = Collaborator::factory()->create();
    CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id, 'amount' => 70,
        'status' => CommissionStatus::APPROVED->value, 'approved_at' => now()->subMonthNoOverflow(),
    ]);
    CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id, 'amount' => 30,
        'status' => CommissionStatus::APPROVED->value, 'approved_at' => now(),
    ]);

    $this->actingAs($collaborator->user)->getJson('/api/collaborator')
        ->assertJsonPath('stats.monthEarned', 30)
        ->assertJsonPath('stats.balanceOwed', 100);

    $lastMonth = now()->subMonthNoOverflow()->format('Y-m');
    $this->actingAs($collaborator->user)->getJson("/api/collaborator?month={$lastMonth}")
        ->assertJsonPath('stats.monthEarned', 70);
});

test('the commission list hides customer details and can be filtered', function () {
    $collaborator = Collaborator::factory()->create();
    $approved = CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id, 'status' => CommissionStatus::APPROVED->value, 'approved_at' => now(),
    ]);
    CollaboratorCommission::factory()->create(['collaborator_id' => $collaborator->id]);
    CollaboratorCommission::factory()->create();   // someone else's

    $all = $this->actingAs($collaborator->user)->getJson('/api/collaborator/commissions')
        ->assertOk()->assertJsonCount(2, 'data');
    expect(json_encode($all->json('data')))->not->toContain($approved->order->user->name);

    $this->actingAs($collaborator->user)->getJson('/api/collaborator/commissions?status=APPROVED')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $approved->id);
});

test('a collaborator can update their payout details but not their rate or status', function () {
    $collaborator = Collaborator::factory()->create(['commission_rate' => 10]);

    $this->actingAs($collaborator->user)->putJson('/api/collaborator', [
        'payout_method' => 'Instapay', 'payout_details' => 'nour@instapay',
        'commission_rate' => 99, 'status' => 'SUSPENDED',
    ])->assertOk()->assertJsonPath('data.payoutMethod', 'Instapay');

    $collaborator->refresh();
    expect($collaborator->commission_rate)->toBe(10.0)
        ->and($collaborator->status)->toBe(CollaboratorStatusEnum::ACTIVE->value);
});

test('a collaborator sees their payouts', function () {
    $collaborator = Collaborator::factory()->create();
    CollaboratorPayout::factory()->create(['collaborator_id' => $collaborator->id, 'amount' => 250]);
    CollaboratorPayout::factory()->create();

    $this->actingAs($collaborator->user)->getJson('/api/collaborator/payouts')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.amount', 250);
});

test('a real checkout with a collaborator code creates a pending commission', function () {
    $collaborator = Collaborator::factory()->create(['commission_rate' => 10]);
    $code = PromoCode::factory()->create([
        'collaborator_id' => $collaborator->id, 'discount' => 10, 'is_percent' => true, 'expiry_date' => now()->addDay(),
    ]);
    $buyer = User::factory()->create();
    $cart = Cart::factory()->create(['user_id' => $buyer->id, 'promo_code_id' => $code->id]);
    CartItem::factory()->create([
        'cart_id' => $cart->id, 'quantity' => 2,
        'product_id' => Product::factory()->create(['price' => 500])->id,
    ]);

    $orderId = $this->actingAs($buyer)->postJson('/api/orders', [
        'customerName' => 'Buyer', 'customerAddress' => '1 Street', 'customerMobile' => '01010101010',
        'paymentType' => 'CASH_ON_DELIVERY',
    ])->assertCreated()->json('data.id');

    $commission = Order::findOrFail($orderId)->collaboratorCommission;

    expect($commission->collaborator_id)->toBe($collaborator->id)
        ->and($commission->commission_base)->toBe(900.0)   // 1000 minus the 10% code discount
        ->and($commission->amount)->toBe(90.0)
        ->and($commission->status)->toBe(CommissionStatus::PENDING->value);
});

test('the delivered list holds earned and paid orders of the chosen month only', function () {
    $collaborator = Collaborator::factory()->create();
    $waiting = CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id, 'status' => CommissionStatus::APPROVED->value, 'approved_at' => now(),
    ]);
    $paid = CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id, 'status' => CommissionStatus::PAID->value, 'approved_at' => now(),
    ]);
    CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id, 'status' => CommissionStatus::APPROVED->value,
        'approved_at' => now()->subMonthsNoOverflow(2),
    ]);
    CollaboratorCommission::factory()->create(['collaborator_id' => $collaborator->id]);   // still on its way

    $month = now()->format('Y-m');
    $ids = collect($this->actingAs($collaborator->user)
        ->getJson("/api/collaborator/commissions?delivered=1&month={$month}")
        ->assertOk()->json('data'))->pluck('id');

    expect($ids->all())->toEqualCanonicalizing([$waiting->id, $paid->id]);
});

test('a customer applying from the website still notifies the admins and can read their application back', function () {
    // Notifications are written one row per admin account, so one must exist to receive it.
    \App\Models\Admin::factory()->create();
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/collaborator/apply', ['instagram_url' => 'https://instagram.com/nour'])
        ->assertCreated();

    expect(\App\Models\AdminNotification::where('type', 'collaborator_applied')->count())->toBe(1);

    // The same customer sees the pending profile, and an admin sees it first in the list.
    // fresh(): a real second request loads the user anew; this one object cached "no profile" during apply.
    $this->actingAs($user->fresh())->getJson('/api/collaborator')
        ->assertOk()->assertJsonPath('data.status', 'PENDING');

    $this->app['auth']->forgetGuards();
    \Laravel\Sanctum\Sanctum::actingAs(\App\Models\Admin::factory()->create(), ['*']);
    $this->getJson('/api/admin/collaborators')
        ->assertOk()->assertJsonPath('data.0.user.id', $user->id)->assertJsonPath('data.0.status', 'PENDING');
});
