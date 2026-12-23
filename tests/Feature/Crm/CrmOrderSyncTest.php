<?php

use App\Enums\CrmChannelEnum;
use App\Models\Address;
use App\Models\Admin;
use App\Models\CrmActivity;
use App\Models\CrmContact;
use App\Models\CrmFollowUp;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\Crm\CrmContactService;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\artisan;
use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Sanctum::actingAs(Admin::factory()->create());
    $this->product = Product::factory()->create(['price' => 500]);
    $this->contacts = app(CrmContactService::class);
});

function crmOrder(Product $product, array $overrides = []): array
{
    return $overrides + [
        'mobile' => '01012345678',
        'name' => 'Mona',
        'address' => 'Street 9, Maadi, Cairo',
        'payment_method' => 'CASH_ON_DELIVERY',
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ];
}

test('an order creates and links the contact', function () {
    postJson('/api/admin/orders', crmOrder($this->product))->assertCreated();

    $contact = Order::sole()->crmContact;
    expect($contact->mobile)->toBe('01012345678')
        ->and($contact->name)->toBe('Mona')
        ->and($contact->channel)->toBe(CrmChannelEnum::WEBSITE)
        ->and($contact->user_id)->toBe(Order::sole()->user_id)
        ->and(CrmFollowUp::count())->toBe(0);
});

test('a gift recipient is not tied to the buyer account', function () {
    $buyer = User::factory()->create(['mobile' => '01099999999']);
    Order::factory()->create(['user_id' => $buyer->id, 'recipient_phone' => '01012345678']);

    expect(CrmContact::sole()->mobile)->toBe('01012345678')->and(CrmContact::sole()->user_id)->toBeNull();
});

test('an order closes the chat reminder', function () {
    $contact = $this->contacts->findOrCreate('Mona', '01012345678', CrmChannelEnum::WHATSAPP);
    $followUp = $contact->followUps()->create(['kind' => 'manual', 'due_on' => '2027-01-01']);

    postJson('/api/admin/orders', crmOrder($this->product))->assertCreated();

    expect($followUp->fresh()->done_at)->not->toBeNull();
});

test('leaving pending closes the order reminder', function () {
    $order = Order::factory()->create(['recipient_phone' => '01012345678']);
    $followUp = $order->crmContact->followUps()
        ->create(['kind' => 'manual', 'order_id' => $order->id, 'due_on' => '2027-01-01']);

    $order->update(['status' => 'CANCELED']);

    expect($followUp->fresh()->done_at)->not->toBeNull();
});

test('turning a phoneless chat into an order keeps its history', function () {
    $contact = $this->contacts->findOrCreate('Mona', null, CrmChannelEnum::MESSENGER);

    postJson('/api/admin/orders', crmOrder($this->product, ['crm_contact_id' => $contact->id]))->assertCreated();

    expect(CrmContact::sole()->id)->toBe($contact->id)
        ->and(CrmContact::sole()->mobile)->toBe('01012345678')
        ->and(Order::sole()->crm_contact_id)->toBe($contact->id);
});

test('a broken CRM does not stop the order', function () {
    Schema::drop('crm_follow_ups');

    postJson('/api/admin/orders', crmOrder($this->product))->assertCreated();

    expect(Order::count())->toBe(1);
});

test('backfill links old orders once and adds no reminders', function () {
    $order = Order::factory()->create(['recipient_phone' => '01012345678']);
    Order::query()->update(['crm_contact_id' => null]);
    CrmContact::query()->delete();

    $gone = User::factory()->create(['name' => 'Gone', 'mobile' => null]);
    $gone->forceFill(['anonymized_at' => now()])->save();
    Order::withoutEvents(fn () => Order::factory()->create(['user_id' => $gone->id]));

    artisan('crm:backfill')->assertSuccessful();
    artisan('crm:backfill')->assertSuccessful();

    expect(CrmContact::count())->toBe(1)
        ->and($order->fresh()->crm_contact_id)->not->toBeNull()
        ->and(CrmFollowUp::count())->toBe(0);
});

test('deleting an account removes its contact and notes', function () {
    $user = User::factory()->create(['mobile' => '+201012345678']);
    $address = Address::factory()->create(['user_id' => $user->id]);
    $order = Order::factory()->create(['user_id' => $user->id, 'address_id' => $address->id]);
    $order->crmContact->activities()->create(['type' => 'note', 'outcome' => 'NOTE', 'body' => 'private']);

    app(AccountDeletionService::class)->delete($user);

    expect(CrmContact::count())->toBe(0)
        ->and(CrmActivity::count())->toBe(0)
        ->and($order->fresh())->not->toBeNull();
});
