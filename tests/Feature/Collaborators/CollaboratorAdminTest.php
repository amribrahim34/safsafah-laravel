<?php

use App\Enums\CollaboratorCommissionStatusEnum as CommissionStatus;
use App\Enums\CollaboratorStatusEnum;
use App\Models\Admin;
use App\Models\Collaborator;
use App\Models\CollaboratorCommission;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Admin::factory()->create();
    Sanctum::actingAs($this->admin, ['*']);
});

test('collaborator admin endpoints require an admin', function () {
    $this->app['auth']->forgetGuards();

    $this->getJson('/api/admin/collaborators')->assertUnauthorized();
});

test('a regular customer cannot reach the admin endpoints', function () {
    $this->app['auth']->forgetGuards();
    $this->actingAs(Collaborator::factory()->create()->user)->getJson('/api/admin/collaborators')->assertForbidden();
});

test('applications waiting for a decision are listed first and can be searched', function () {
    $active = Collaborator::factory()->create();
    $pending = Collaborator::factory()->pending()->create();

    $this->getJson('/api/admin/collaborators')
        ->assertOk()
        ->assertJsonPath('data.0.id', $pending->id)
        ->assertJsonPath('data.1.id', $active->id)
        ->assertJsonStructure(['data' => [['id', 'status', 'commission_rate', 'user' => ['name', 'email'], 'balance_owed']], 'meta', 'links']);

    $this->getJson('/api/admin/collaborators?status=ACTIVE')->assertJsonCount(1, 'data');
    $this->getJson('/api/admin/collaborators?search=' . urlencode($pending->user->name))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $pending->id);
});

test('approving an application sets the status, the rate and the approval date', function () {
    $collaborator = Collaborator::factory()->pending()->create();

    $this->putJson("/api/admin/collaborators/{$collaborator->id}", [
        'status' => 'ACTIVE', 'commission_rate' => 15, 'notes' => 'Skincare creator, 80k followers',
    ])->assertOk()
        ->assertJsonPath('data.status', 'ACTIVE')
        ->assertJsonPath('data.commission_rate', 15);

    $collaborator->refresh();
    expect($collaborator->approved_at)->not->toBeNull()
        ->and($collaborator->notes)->toBe('Skincare creator, 80k followers');
});

test('the rate must be a percentage and the status a known one', function () {
    $collaborator = Collaborator::factory()->create();

    $this->putJson("/api/admin/collaborators/{$collaborator->id}", ['commission_rate' => 101])
        ->assertUnprocessable()->assertJsonValidationErrors('commission_rate');
    $this->putJson("/api/admin/collaborators/{$collaborator->id}", ['status' => 'WHATEVER'])
        ->assertUnprocessable()->assertJsonValidationErrors('status');
});

test('an admin gives a collaborator a code through the promo code endpoint', function () {
    $collaborator = Collaborator::factory()->create();

    $this->postJson('/api/admin/promo-codes', [
        'code' => 'NOUR10', 'discount' => 10, 'is_percent' => true, 'collaborator_id' => $collaborator->id,
    ])->assertSuccessful()->assertJsonPath('data.collaborator_id', $collaborator->id);

    $this->getJson("/api/admin/collaborators/{$collaborator->id}")
        ->assertOk()
        ->assertJsonPath('data.promo_codes.0.code', 'NOUR10')
        ->assertJsonStructure(['stats' => ['balanceOwed', 'totalPaid', 'monthEarned', 'pendingOrders']]);

    $this->postJson('/api/admin/promo-codes', ['code' => 'BAD', 'discount' => 5, 'collaborator_id' => 99999])
        ->assertUnprocessable()->assertJsonValidationErrors('collaborator_id');
});

test('an admin sees which orders were paid and which are still owed', function () {
    $collaborator = Collaborator::factory()->create();
    CollaboratorCommission::factory()->create(['collaborator_id' => $collaborator->id, 'status' => CommissionStatus::APPROVED->value]);
    CollaboratorCommission::factory()->create(['collaborator_id' => $collaborator->id, 'status' => CommissionStatus::PENDING->value]);

    $this->getJson("/api/admin/collaborators/{$collaborator->id}/commissions")
        ->assertOk()->assertJsonCount(2, 'data');
    $this->getJson("/api/admin/collaborators/{$collaborator->id}/commissions?status=APPROVED")
        ->assertJsonCount(1, 'data')
        ->assertJsonStructure(['data' => [['order_id', 'order_total', 'customer_name', 'amount', 'status', 'paid_at']]]);
});

test('paying a collaborator settles every delivered, unpaid commission and nothing else', function () {
    $collaborator = Collaborator::factory()->create();
    $owed = CollaboratorCommission::factory()->count(2)->create([
        'collaborator_id' => $collaborator->id, 'amount' => 50, 'status' => CommissionStatus::APPROVED->value,
    ]);
    $inProgress = CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id, 'amount' => 80, 'status' => CommissionStatus::PENDING->value,
    ]);
    $someoneElses = CollaboratorCommission::factory()->create(['amount' => 40, 'status' => CommissionStatus::APPROVED->value]);

    $this->postJson("/api/admin/collaborators/{$collaborator->id}/payouts", [
        'method' => 'Vodafone Cash', 'reference' => 'TX-1001',
    ])->assertCreated()
        ->assertJsonPath('data.amount', 100)
        ->assertJsonPath('data.commissions_count', 2)
        ->assertJsonPath('data.reference', 'TX-1001');

    foreach ($owed as $commission) {
        expect($commission->fresh()->status)->toBe(CommissionStatus::PAID->value)
            ->and($commission->fresh()->payout_id)->not->toBeNull();
    }
    expect($inProgress->fresh()->status)->toBe(CommissionStatus::PENDING->value)
        ->and($someoneElses->fresh()->status)->toBe(CommissionStatus::APPROVED->value);

    // The collaborator now sees it as paid, with nothing owed.
    $this->actingAs($collaborator->user)->getJson('/api/collaborator')
        ->assertJsonPath('stats.balanceOwed', 0)->assertJsonPath('stats.totalPaid', 100);
});

test('a payout can cover chosen commissions only, and rejects ones that cannot be paid', function () {
    $collaborator = Collaborator::factory()->create();
    [$first, $second] = CollaboratorCommission::factory()->count(2)->create([
        'collaborator_id' => $collaborator->id, 'amount' => 60, 'status' => CommissionStatus::APPROVED->value,
    ]);
    $notDelivered = CollaboratorCommission::factory()->create(['collaborator_id' => $collaborator->id]);

    $this->postJson("/api/admin/collaborators/{$collaborator->id}/payouts", ['commission_ids' => [$first->id, $notDelivered->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('commission_ids');
    expect($first->fresh()->status)->toBe(CommissionStatus::APPROVED->value);   // nothing half-paid

    $this->postJson("/api/admin/collaborators/{$collaborator->id}/payouts", ['commission_ids' => [$first->id]])
        ->assertCreated()->assertJsonPath('data.amount', 60);
    expect($second->fresh()->status)->toBe(CommissionStatus::APPROVED->value);
});

test('there must be something to pay', function () {
    $collaborator = Collaborator::factory()->create();

    $this->postJson("/api/admin/collaborators/{$collaborator->id}/payouts", [])
        ->assertUnprocessable()->assertJsonValidationErrors('commission_ids');
});

test('paying twice does not pay the same commission twice', function () {
    $collaborator = Collaborator::factory()->create();
    CollaboratorCommission::factory()->create([
        'collaborator_id' => $collaborator->id, 'amount' => 60, 'status' => CommissionStatus::APPROVED->value,
    ]);

    $this->postJson("/api/admin/collaborators/{$collaborator->id}/payouts", [])->assertCreated();
    $this->postJson("/api/admin/collaborators/{$collaborator->id}/payouts", [])->assertUnprocessable();

    $this->getJson("/api/admin/collaborators/{$collaborator->id}/payouts")->assertJsonCount(1, 'data');
});

test('an admin adds an existing customer as an active collaborator', function () {
    $user = User::factory()->create();

    $this->postJson('/api/admin/collaborators', [
        'user_id' => $user->id, 'commission_rate' => 12, 'requested_code' => ' nour12 ',
        'instagram_url' => 'https://instagram.com/nour', 'payout_method' => 'Vodafone Cash', 'payout_details' => '01012345678',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'ACTIVE')
        ->assertJsonPath('data.commission_rate', 12)
        ->assertJsonPath('data.requested_code', 'NOUR12')
        ->assertJsonPath('data.user.id', $user->id);

    expect(Collaborator::where('user_id', $user->id)->first()->approved_at)->not->toBeNull();
});

test('a collaborator added by hand starts at the default rate and raises no application notification', function () {
    $user = User::factory()->create();

    $this->postJson('/api/admin/collaborators', ['user_id' => $user->id, 'status' => 'PENDING'])
        ->assertCreated()->assertJsonPath('data.commission_rate', 10)->assertJsonPath('data.status', 'PENDING');

    expect(\App\Models\AdminNotification::count())->toBe(0);
});

test('the same account cannot join twice and the account must exist', function () {
    $existing = Collaborator::factory()->create();

    $this->postJson('/api/admin/collaborators', ['user_id' => $existing->user_id])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');
    $this->postJson('/api/admin/collaborators', ['user_id' => 999999])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');
    $this->postJson('/api/admin/collaborators', [])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');
});

test('a requested code that is already a promo code is refused when adding', function () {
    PromoCode::factory()->create(['code' => 'TAKEN10']);

    $this->postJson('/api/admin/collaborators', ['user_id' => User::factory()->create()->id, 'requested_code' => 'taken10'])
        ->assertUnprocessable()->assertJsonValidationErrors('requested_code');
});

test('an admin edits the profile, social links and payout details', function () {
    $collaborator = Collaborator::factory()->create();

    $this->putJson("/api/admin/collaborators/{$collaborator->id}", [
        'tiktok_url' => 'https://tiktok.com/@nour', 'payout_method' => 'InstaPay', 'payout_details' => 'nour@instapay',
        'requested_code' => 'NOUR20', 'instagram_url' => null,
    ])->assertOk()
        ->assertJsonPath('data.tiktok_url', 'https://tiktok.com/@nour')
        ->assertJsonPath('data.payout_method', 'InstaPay')
        ->assertJsonPath('data.instagram_url', null);

    $this->putJson("/api/admin/collaborators/{$collaborator->id}", ['facebook_url' => 'not a url'])
        ->assertUnprocessable()->assertJsonValidationErrors('facebook_url');
});

test('the requested code can stay as it is after it became a real promo code', function () {
    $collaborator = Collaborator::factory()->create(['requested_code' => 'NOUR10']);
    PromoCode::factory()->create(['code' => 'NOUR10', 'collaborator_id' => $collaborator->id]);

    $this->putJson("/api/admin/collaborators/{$collaborator->id}", ['requested_code' => 'nour10', 'notes' => 'ok'])
        ->assertOk();

    PromoCode::factory()->create(['code' => 'OTHER5']);
    $this->putJson("/api/admin/collaborators/{$collaborator->id}", ['requested_code' => 'OTHER5'])
        ->assertUnprocessable()->assertJsonValidationErrors('requested_code');
});

test('a collaborator with no history can be deleted and their code stays as a plain code', function () {
    $collaborator = Collaborator::factory()->create();
    $code = PromoCode::factory()->create(['code' => 'GONE10', 'collaborator_id' => $collaborator->id]);

    $this->deleteJson("/api/admin/collaborators/{$collaborator->id}")->assertNoContent();

    expect(Collaborator::find($collaborator->id))->toBeNull()
        ->and($code->fresh()->collaborator_id)->toBeNull()
        ->and(User::find($collaborator->user_id))->not->toBeNull();
});

test('a collaborator with commissions or payouts cannot be deleted, only suspended', function () {
    $withCommission = Collaborator::factory()->create();
    CollaboratorCommission::factory()->create(['collaborator_id' => $withCommission->id, 'status' => CommissionStatus::PENDING->value]);

    $this->deleteJson("/api/admin/collaborators/{$withCommission->id}")
        ->assertUnprocessable()->assertJsonValidationErrors('collaborator');
    expect(Collaborator::find($withCommission->id))->not->toBeNull();

    $this->putJson("/api/admin/collaborators/{$withCommission->id}", ['status' => 'SUSPENDED'])
        ->assertOk()->assertJsonPath('data.status', 'SUSPENDED');
});

test('existing promo codes can be attached to a collaborator in one go', function () {
    $collaborator = Collaborator::factory()->create();
    [$first, $second] = PromoCode::factory()->count(2)->create(['collaborator_id' => null]);
    $untouched = PromoCode::factory()->create(['collaborator_id' => null]);

    $this->postJson("/api/admin/collaborators/{$collaborator->id}/promo-codes", [
        'promo_code_ids' => [$first->id, $second->id],
    ])->assertOk()->assertJsonCount(2, 'data.promo_codes');

    expect($first->fresh()->collaborator_id)->toBe($collaborator->id)
        ->and($second->fresh()->collaborator_id)->toBe($collaborator->id)
        ->and($untouched->fresh()->collaborator_id)->toBeNull();

    // Attaching the same code again is harmless.
    $this->postJson("/api/admin/collaborators/{$collaborator->id}/promo-codes", ['promo_code_ids' => [$first->id]])->assertOk();
});

test('a code that belongs to another collaborator is refused and nothing is attached', function () {
    $owner = Collaborator::factory()->create();
    $other = Collaborator::factory()->create();
    $owned = PromoCode::factory()->create(['collaborator_id' => $owner->id]);
    $free = PromoCode::factory()->create(['collaborator_id' => null]);

    $this->postJson("/api/admin/collaborators/{$other->id}/promo-codes", ['promo_code_ids' => [$free->id, $owned->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('promo_code_ids');

    expect($owned->fresh()->collaborator_id)->toBe($owner->id)
        ->and($free->fresh()->collaborator_id)->toBeNull();
});

test('attaching needs real promo codes', function () {
    $collaborator = Collaborator::factory()->create();

    $this->postJson("/api/admin/collaborators/{$collaborator->id}/promo-codes", [])
        ->assertUnprocessable()->assertJsonValidationErrors('promo_code_ids');
    $this->postJson("/api/admin/collaborators/{$collaborator->id}/promo-codes", ['promo_code_ids' => [99999]])
        ->assertUnprocessable()->assertJsonValidationErrors('promo_code_ids.0');
});

test('a code can be taken back from its collaborator but not from someone else', function () {
    $collaborator = Collaborator::factory()->create();
    $other = Collaborator::factory()->create();
    $code = PromoCode::factory()->create(['collaborator_id' => $collaborator->id]);

    $this->deleteJson("/api/admin/collaborators/{$other->id}/promo-codes/{$code->id}")->assertNotFound();
    expect($code->fresh()->collaborator_id)->toBe($collaborator->id);

    $this->deleteJson("/api/admin/collaborators/{$collaborator->id}/promo-codes/{$code->id}")
        ->assertOk()->assertJsonCount(0, 'data.promo_codes');
    expect($code->fresh()->collaborator_id)->toBeNull();
});

test('the promo code list shows the collaborator and can be limited to codes nobody owns', function () {
    $collaborator = Collaborator::factory()->create();
    $owned = PromoCode::factory()->create(['collaborator_id' => $collaborator->id]);
    $free = PromoCode::factory()->create(['collaborator_id' => null]);

    $this->getJson('/api/admin/promo-codes')
        ->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonFragment(['id' => $owned->id, 'collaborator_name' => $collaborator->user->name]);

    $this->getJson('/api/admin/promo-codes?unassigned=1')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $free->id);
});

test('only orders placed after a code is attached earn a commission', function () {
    $collaborator = Collaborator::factory()->create(['commission_rate' => 10]);
    $code = PromoCode::factory()->create(['collaborator_id' => null]);
    $before = Order::factory()->create(['promo_code_id' => $code->id, 'subtotal' => 1000, 'discount' => 0]);

    $this->postJson("/api/admin/collaborators/{$collaborator->id}/promo-codes", ['promo_code_ids' => [$code->id]])->assertOk();

    $after = Order::factory()->create(['promo_code_id' => $code->id, 'subtotal' => 1000, 'discount' => 0]);

    expect($before->fresh()->collaboratorCommission)->toBeNull()
        ->and($after->fresh()->collaboratorCommission)->not->toBeNull()
        ->and($after->fresh()->collaboratorCommission->collaborator_id)->toBe($collaborator->id);
});
