<?php

use App\Enums\CrmChannelEnum;
use App\Events\OrderStatusChanged;
use App\Models\Admin;
use App\Models\CrmActivity;
use App\Models\CrmContact;
use App\Models\CrmFollowUp;
use App\Models\Order;
use App\Models\User;
use App\Services\Crm\CrmContactService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Sanctum::actingAs(Admin::factory()->create());
    $this->travelTo(Carbon::parse('2027-01-10 12:00', 'Africa/Cairo'));
});

function pendingOrder(array $overrides = []): Order
{
    return Order::factory()->create($overrides + ['recipient_phone' => '01012345678']);
}

function chat(string $dueOn = '2027-01-10'): CrmFollowUp
{
    $contact = app(CrmContactService::class)->findOrCreate('Mona', null, CrmChannelEnum::MESSENGER);

    return $contact->followUps()->create(['kind' => 'manual', 'due_on' => $dueOn, 'note' => 'asked about SPF']);
}

function logOrder(Order $order, string $outcome, array $extra = [])
{
    return postJson("/api/admin/crm/orders/{$order->id}/log", ['outcome' => $outcome] + $extra);
}

function logReminder(CrmFollowUp $followUp, string $outcome, array $extra = [])
{
    return postJson("/api/admin/crm/follow-ups/{$followUp->id}/log", ['outcome' => $outcome] + $extra);
}

function todayOrderIds(): array
{
    return array_column(getJson('/api/admin/crm/today')->assertOk()->json('orders'), 'id');
}

test('today lists pending orders without a reminder and due reminders', function () {
    $pending = pendingOrder();
    pendingOrder(['status' => 'CONFIRMED']);
    $due = chat('2027-01-09');
    chat('2027-01-11');

    $response = getJson('/api/admin/crm/today')->assertOk();

    expect(array_column($response->json('orders'), 'id'))->toBe([$pending->id])
        ->and($response->json('orders.0.follow_up.state'))->toBe('not_contacted')
        ->and(array_column($response->json('follow_ups'), 'id'))->toBe([$due->id])
        ->and($response->json('follow_ups.0.contact.name'))->toBe('Mona')
        ->and($response->json('follow_ups.0.order_id'))->toBeNull();
});

test('no answer moves the order to tomorrow and counts', function () {
    $order = pendingOrder();

    logOrder($order, 'NO_ANSWER')->assertOk()->assertJsonPath('data.follow_up.no_answer_count', 1);
    logOrder($order, 'NO_ANSWER')->assertOk()
        ->assertJsonPath('data.follow_up.state', 'no_answer')
        ->assertJsonPath('data.follow_up.no_answer_count', 2);

    expect(todayOrderIds())->toBe([])
        ->and(CrmFollowUp::sole()->due_on)->toBe('2027-01-11')
        ->and(CrmContact::sole()->last_contacted_at)->toBeNull();
});

test('a sent message waits until tomorrow for a reply', function () {
    $order = pendingOrder();

    logOrder($order, 'MESSAGED')->assertOk()->assertJsonPath('data.follow_up.state', 'contacted');

    expect(CrmFollowUp::sole()->due_on)->toBe('2027-01-11')
        ->and(CrmContact::sole()->last_contacted_at)->not->toBeNull();
});

test('a pending order comes back when its reminder is closed', function () {
    $order = pendingOrder();
    logOrder($order, 'NO_ANSWER');

    patchJson('/api/admin/crm/follow-ups/'.CrmFollowUp::sole()->id, ['done' => true])->assertOk();

    expect(todayOrderIds())->toBe([$order->id]);
});

test('a note writes something down without counting as contact', function () {
    $order = pendingOrder();

    logOrder($order, 'NOTE')->assertStatus(422);
    logOrder($order, 'NOTE', ['note' => 'call after 6'])->assertOk()
        ->assertJsonPath('data.follow_up.state', 'not_contacted')
        ->assertJsonPath('data.follow_up.activities.0.body', 'call after 6');

    expect(todayOrderIds())->toBe([$order->id]);
});

test('confirming changes the status once and refuses a second tap', function () {
    Event::fake([OrderStatusChanged::class]);
    $order = pendingOrder();
    logOrder($order, 'NO_ANSWER');

    logOrder($order, 'CONFIRMED')->assertOk()->assertJsonPath('data.status', 'CONFIRMED');
    logOrder($order, 'CONFIRMED')->assertStatus(422);

    Event::assertDispatchedTimes(OrderStatusChanged::class, 1);
    expect(CrmFollowUp::open()->count())->toBe(0)
        ->and(CrmActivity::where('outcome', 'CONFIRMED')->count())->toBe(1)
        ->and(todayOrderIds())->toBe([]);
});

test('an order that was never linked can still be logged', function () {
    $order = pendingOrder();
    Order::query()->update(['crm_contact_id' => null]);
    CrmContact::query()->delete();

    logOrder($order, 'NO_ANSWER')->assertOk();

    expect($order->fresh()->crm_contact_id)->not->toBeNull();
});

test('quick add saves the chat with a reminder for the next cairo day', function () {
    $this->travelTo(Carbon::parse('2027-01-10 00:30', 'Africa/Cairo'));

    postJson('/api/admin/crm/contacts', [
        'name' => 'Mona', 'mobile' => '+201012345678', 'channel' => 'WHATSAPP', 'note' => 'asked about SPF',
    ])->assertCreated()->assertJsonPath('data.mobile', '01012345678');

    expect(CrmFollowUp::sole()->due_on)->toBe('2027-01-11')
        ->and(CrmFollowUp::sole()->note)->toBe('asked about SPF')
        ->and(CrmActivity::sole()->body)->toBe('asked about SPF');
});

test('quick add reuses the contact and refuses a bad number', function () {
    $chat = ['name' => 'Mona', 'mobile' => '01012345678', 'channel' => 'WHATSAPP', 'note' => 'a'];
    postJson('/api/admin/crm/contacts', $chat)->assertCreated();
    postJson('/api/admin/crm/contacts', ['name' => 'Other', 'remind_on' => '2027-01-20'] + $chat)->assertCreated();

    expect(CrmContact::sole()->name)->toBe('Mona')->and(CrmFollowUp::count())->toBe(2);

    postJson('/api/admin/crm/contacts', ['mobile' => '12345'] + $chat)->assertStatus(422);
    postJson('/api/admin/crm/contacts', ['mobile' => null, 'channel' => 'MESSENGER'] + $chat)->assertCreated();
    getJson('/api/admin/crm/contacts/'.CrmContact::first()->id)->assertOk()->assertJsonPath('data.name', 'Mona');
});

test('reached closes the reminder and can set the next one', function () {
    $followUp = chat();

    logReminder($followUp, 'REACHED', ['next_on' => '2027-01-15', 'note' => 'wants it next week'])->assertOk();
    logReminder($followUp, 'REACHED')->assertStatus(422);

    expect($followUp->fresh()->done_at)->not->toBeNull()
        ->and(CrmFollowUp::open()->sole()->due_on)->toBe('2027-01-15')
        ->and(CrmContact::sole()->last_contacted_at)->not->toBeNull();
});

test('no answer on a reminder moves it to tomorrow and it cannot be confirmed', function () {
    $followUp = chat();

    logReminder($followUp, 'CONFIRMED')->assertStatus(422);
    logReminder($followUp, 'NO_ANSWER')->assertOk();

    expect($followUp->fresh()->due_on)->toBe('2027-01-11')->and($followUp->fresh()->done_at)->toBeNull();
});

test('a reminder can be postponed', function () {
    $followUp = chat();

    patchJson("/api/admin/crm/follow-ups/{$followUp->id}", [])->assertStatus(422);
    patchJson("/api/admin/crm/follow-ups/{$followUp->id}", ['due_on' => '2027-01-13'])->assertOk()
        ->assertJsonPath('data.due_on', '2027-01-13');
});

test('the orders list and page carry the follow-up state', function () {
    $order = pendingOrder();

    getJson('/api/admin/orders')->assertOk()->assertJsonPath('data.0.follow_up.state', 'not_contacted');
    getJson("/api/admin/orders/{$order->id}")->assertOk()->assertJsonPath('data.follow_up.state', 'not_contacted');
});

test('customers cannot use it', function () {
    Sanctum::actingAs(User::factory()->create());

    getJson('/api/admin/crm/today')->assertForbidden();
});

test('a customer who asks to be called later moves to that day', function () {
    $order = pendingOrder();

    logOrder($order, 'REACHED')->assertStatus(422);
    logOrder($order, 'REACHED', ['next_on' => '2027-01-17', 'note' => 'call Sunday'])->assertOk()
        ->assertJsonPath('data.follow_up.state', 'contacted')
        ->assertJsonPath('data.status', 'PENDING');

    expect(todayOrderIds())->toBe([])
        ->and(CrmFollowUp::sole()->due_on)->toBe('2027-01-17')
        ->and(CrmFollowUp::sole()->note)->toBe('call Sunday');
});
