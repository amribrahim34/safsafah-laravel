<?php

use App\Models\Admin;
use App\Models\CrmContact;
use App\Models\CrmFollowUp;
use App\Models\Order;
use App\Models\Product;
use App\Mail\CrmDailySummaryMail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\artisan;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Sanctum::actingAs(Admin::factory()->create(['email' => 'owner@safsafah.com']));
    $this->travelTo(Carbon::parse('2027-06-01 12:00', 'Africa/Cairo'));
});

function orderOf(array $products, string $mobile = '01012345678'): Order
{
    $order = Order::factory()->create(['recipient_phone' => $mobile]);

    foreach ($products as [$product, $quantity]) {
        $order->items()->create([
            'product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => 100, 'total' => 100 * $quantity,
        ]);
    }

    return $order->fresh();
}

function serum(?int $days = 60): Product
{
    return Product::factory()->create(['name_ar' => 'سيروم', 'refill_days' => $days]);
}

/** @return array<int, array{string, string}> */
function openReminders(): array
{
    return CrmFollowUp::open()->orderBy('due_on')->get()->map(fn ($f) => [$f->kind, $f->due_on])->all();
}

test('completing an order schedules a check-in and refills', function () {
    $order = orderOf([[serum(60), 2], [serum(null), 1]]);

    expect(openReminders())->toBe([]);

    $order->update(['status' => 'COMPLETED']);

    expect(openReminders())->toBe([['check_in', '2027-06-06'], ['refill', '2027-09-29']]);
});

test('undoing and completing again leaves one of each', function () {
    $order = orderOf([[serum(30), 1]]);

    $order->update(['status' => 'COMPLETED']);
    $order->update(['status' => 'REFUNDED']);
    expect(openReminders())->toBe([]);

    $order->update(['status' => 'COMPLETED']);
    expect(openReminders())->toHaveCount(2);
});

test('a customer who asked not to be contacted gets no reminders', function () {
    $order = orderOf([[serum(), 1]]);
    $order->crmContact->update(['opted_out_at' => now()]);

    $order->update(['status' => 'COMPLETED']);

    expect(openReminders())->toBe([]);
});

test('marking do not contact closes reminders already scheduled', function () {
    $order = orderOf([[serum(), 1]]);
    $order->update(['status' => 'COMPLETED']);

    patchJson("/api/admin/crm/contacts/{$order->crm_contact_id}", ['opted_out' => true])->assertOk();

    expect(openReminders())->toBe([]);
});

test('buying the product again drops the old refill reminder', function () {
    $product = serum();
    orderOf([[$product, 1]])->update(['status' => 'COMPLETED']);

    postJson('/api/admin/orders', [
        'mobile' => '01012345678', 'name' => 'Mona', 'address' => 'x', 'payment_method' => 'CASH_ON_DELIVERY',
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ])->assertCreated();

    expect(array_column(openReminders(), 0))->toBe(['check_in']);
});

test('no answer on a completed order leaves its reminders where they are', function () {
    $order = orderOf([[serum(), 1]]);
    $order->update(['status' => 'COMPLETED']);

    postJson("/api/admin/crm/orders/{$order->id}/log", ['outcome' => 'NO_ANSWER'])->assertOk();

    expect(openReminders())->toBe([['manual', '2027-06-02'], ['check_in', '2027-06-06'], ['refill', '2027-07-31']]);
});

test('a reminder failure does not stop the status change', function () {
    $order = orderOf([[serum(), 1]]);
    Schema::drop('crm_follow_ups');

    $order->update(['status' => 'COMPLETED']);

    expect($order->fresh()->status)->toBe('COMPLETED');
});

test('due reminders name the product on today', function () {
    orderOf([[serum(1), 1]])->update(['status' => 'COMPLETED']);
    $this->travelTo(Carbon::parse('2027-06-02 12:00', 'Africa/Cairo'));

    getJson('/api/admin/crm/today')->assertOk()
        ->assertJsonPath('follow_ups.0.kind', 'refill')
        ->assertJsonPath('follow_ups.0.product_name', 'سيروم');
});

test('saves and clears how long a product lasts', function () {
    $category = \App\Models\Category::factory()->create();
    $product = serum(null);
    $payload = [
        'name_ar' => 'x', 'name_en' => 'x', 'price' => 100,
        'category_ids' => [$category->id], 'brand_id' => \App\Models\Brand::factory()->create()->id,
    ];

    postJson("/api/admin/products/{$product->id}", $payload + ['refill_days' => 45, '_method' => 'PUT'])
        ->assertOk()->assertJsonPath('data.refill_days', 45);
    postJson("/api/admin/products/{$product->id}", $payload + ['refill_days' => 0, '_method' => 'PUT'])->assertStatus(422);
    postJson("/api/admin/products/{$product->id}", $payload + ['refill_days' => '', '_method' => 'PUT'])
        ->assertOk()->assertJsonPath('data.refill_days', null);
});

test('emails the admins what is waiting today', function () {
    Mail::fake();
    orderOf([[serum(), 1]]);

    artisan('crm:daily-summary')->assertSuccessful();

    Mail::assertSent(CrmDailySummaryMail::class, function ($mail) {
        $html = $mail->render();

        return $mail->hasTo('owner@safsafah.com')
            && str_contains($html, '/follow-up')
            && ! str_contains($html, '01012345678');
    });
});

test('sends nothing when nothing is waiting', function () {
    Mail::fake();

    artisan('crm:daily-summary')->assertSuccessful();

    Mail::assertNothingSent();
});

test('the summary is scheduled for ten in cairo', function () {
    $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'crm:daily-summary'));

    expect($event?->expression)->toBe('0 10 * * *')->and($event->timezone)->toBe('Africa/Cairo');
});
