<?php

use App\Enums\CrmChannelEnum;
use App\Models\Admin;
use App\Models\CrmContact;
use App\Models\CrmFollowUp;
use App\Models\Order;
use App\Models\PromoCode;
use App\Services\Crm\CrmContactService;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Sanctum::actingAs(Admin::factory()->create());
    $this->travelTo(Carbon::parse('2027-06-01 12:00', 'Africa/Cairo'));
});

function customer(string $name, ?string $mobile = null, array $attributes = []): CrmContact
{
    $contact = app(CrmContactService::class)->findOrCreate($name, $mobile, CrmChannelEnum::WHATSAPP);
    $contact->forceFill($attributes)->save();

    return $contact;
}

function boughtBy(CrmContact $contact, int $daysAgo, string $status = 'COMPLETED'): Order
{
    return Order::factory()->create([
        'recipient_phone' => $contact->mobile, 'status' => $status, 'created_at' => now()->subDays($daysAgo),
    ]);
}

/** @return string[] */
function listed(string $query = ''): array
{
    return collect(getJson('/api/admin/crm/contacts?'.$query)->assertOk()->json('data'))
        ->pluck('name')->sort()->values()->all();
}

test('lists customers with their order and offer figures', function () {
    $mona = customer('Mona', '01000000001');
    boughtBy($mona, 10);
    boughtBy($mona, 90);
    $mona->activities()->create(['type' => 'offer', 'body' => '10% off']);

    getJson('/api/admin/crm/contacts')->assertOk()
        ->assertJsonPath('data.0.orders_count', 2)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.last_order_at', fn ($at) => str_starts_with($at, '2027-05-22'))
        ->assertJsonPath('data.0.last_offer_at', fn ($at) => str_starts_with($at, '2027-06-01'));
});

test('searches by name or by a number typed any way', function () {
    customer('Mona', '01000000001');
    customer('Sara', '01000000002');

    expect(listed('search=Sar'))->toBe(['Sara'])
        ->and(listed('search='.urlencode('+20 100 000 0001')))->toBe(['Mona']);
});

test('filters customers not contacted in thirty days', function () {
    customer('Never');
    customer('Old', null, ['last_contacted_at' => now()->subDays(31)]);
    customer('Recent', null, ['last_contacted_at' => now()->subDays(29)]);
    customer('Quiet', null, ['opted_out_at' => now()]);

    expect(listed('filter=stale'))->toBe(['Never', 'Old']);
});

test('filters customers never offered anything', function () {
    customer('Plain');
    customer('Offered')->activities()->create(['type' => 'offer', 'body' => 'x']);
    customer('Quiet', null, ['opted_out_at' => now()]);

    expect(listed('filter=never_offered'))->toBe(['Plain']);
});

test('filters buyers who have not ordered in sixty days', function () {
    boughtBy(customer('Lapsed', '01000000001'), 61);
    $back = customer('Back', '01000000002');
    boughtBy($back, 100);
    boughtBy($back, 5);
    boughtBy(customer('Canceled', '01000000003'), 100, 'CANCELED');
    boughtBy(customer('Refunded', '01000000004'), 100, 'REFUNDED');
    boughtBy(customer('Failed', '01000000005'), 100, 'FAILED');
    customer('Lead', '01000000006');
    boughtBy(customer('Quiet', '01000000007', ['opted_out_at' => now()]), 100);

    expect(listed('filter=lapsed'))->toBe(['Lapsed'])
        ->and(listed('filter=opted_out'))->toBe(['Quiet']);
});

test('logs an offer with its code and counts it as contact', function () {
    $contact = customer('Mona', '01000000001');
    $code = PromoCode::create(['code' => 'SARA10', 'discount' => 10, 'is_percent' => true, 'active' => true, 'times_used' => 0]);

    postJson("/api/admin/crm/contacts/{$contact->id}/offers", [])->assertStatus(422);
    postJson("/api/admin/crm/contacts/{$contact->id}/offers", ['body' => '10% off', 'promo_code_id' => $code->id])
        ->assertCreated();

    getJson("/api/admin/crm/contacts/{$contact->id}")->assertOk()
        ->assertJsonPath('data.activities.0.type', 'offer')
        ->assertJsonPath('data.activities.0.body', '10% off')
        ->assertJsonPath('data.activities.0.promo_code', 'SARA10');
    expect($contact->fresh()->last_contacted_at)->not->toBeNull();
});

test('shows a customer with orders and open reminders only', function () {
    $contact = customer('Mona', '01000000001');
    $order = boughtBy($contact, 3, 'PENDING');
    $contact->followUps()->create(['kind' => 'manual', 'order_id' => $order->id, 'due_on' => '2027-06-05']);
    $contact->followUps()->create(['kind' => 'manual', 'due_on' => '2027-06-01', 'done_at' => now()]);

    getJson("/api/admin/crm/contacts/{$contact->id}")->assertOk()
        ->assertJsonPath('data.orders.0.id', $order->id)
        ->assertJsonCount(1, 'data.follow_ups')
        ->assertJsonPath('data.follow_ups.0.order_status', 'PENDING')
        ->assertJsonPath('data.follow_ups.0.contact.name', 'Mona');
    getJson("/api/admin/orders/{$order->id}")->assertJsonPath('data.crm_contact_id', $contact->id);
});

test('do not contact stops offers and chat reminders but keeps an order reminder', function () {
    $contact = customer('Mona', '01000000001');
    $order = boughtBy($contact, 1, 'PENDING');
    $chat = $contact->followUps()->create(['kind' => 'manual', 'due_on' => '2027-06-01']);
    $delivery = $contact->followUps()->create(['kind' => 'manual', 'order_id' => $order->id, 'due_on' => '2027-06-01']);

    patchJson("/api/admin/crm/contacts/{$contact->id}", ['opted_out' => true])->assertOk();

    expect($chat->fresh()->done_at)->not->toBeNull()->and($delivery->fresh()->done_at)->toBeNull();
    postJson("/api/admin/crm/contacts/{$contact->id}/offers", ['body' => 'x'])->assertStatus(422);

    patchJson("/api/admin/crm/contacts/{$contact->id}", ['opted_out' => false])->assertOk();
    expect($contact->fresh()->opted_out_at)->toBeNull();
});

test('merging keeps do not contact and the latest contact date', function () {
    $known = customer('Known', '01000000001', ['last_contacted_at' => now()->subDays(40)]);
    $chat = customer('Chat', null, ['opted_out_at' => now(), 'last_contacted_at' => now()->subDay()]);

    app(CrmContactService::class)->adoptMobile($chat, '01000000001');

    expect($known->fresh()->opted_out_at)->not->toBeNull()
        ->and($known->fresh()->last_contacted_at->toDateString())->toBe(now()->subDay()->toDateString());
});

test('an offer does not keep a customer\'s second number after they delete their account', function () {
    $user = \App\Models\User::factory()->create(['mobile' => '01012345678']);
    Order::factory()->create(['user_id' => $user->id, 'recipient_phone' => '01099999999']);
    CrmContact::sole()->activities()->create(['type' => 'offer', 'body' => 'private']);

    app(\App\Services\AccountDeletionService::class)->delete($user);

    expect(CrmContact::count())->toBe(0);
});

test('offers only codes that still work, newest first', function () {
    $code = fn (string $name, array $attributes = []) => PromoCode::create($attributes + [
        'code' => $name, 'discount' => 10, 'is_percent' => true, 'active' => true, 'times_used' => 0,
    ]);
    foreach (range(1, 12) as $i) {
        $code("OLD{$i}");
    }
    $code('OFF', ['active' => false]);
    $code('EXPIRED', ['expiry_date' => now()->subDay()]);
    $code('USEDUP', ['usage_limit' => 2, 'times_used' => 2]);
    $code('NEW', ['expiry_date' => now()->addDay(), 'usage_limit' => 2]);

    $codes = getJson('/api/admin/crm/offer-codes')->assertOk()->json('data');

    expect($codes)->toHaveCount(13)->and($codes[0]['code'])->toBe('NEW');
});

test('finds part of a number however it is typed', function () {
    customer('Mona', '01000000001');
    customer('Sara', '01222222222');

    foreach (['0100000', '٠١٠٠٠٠٠', '0100 000', '+20100000', '0020 100 000'] as $typed) {
        expect(listed('search='.urlencode($typed)))->toBe(['Mona']);
    }
});
