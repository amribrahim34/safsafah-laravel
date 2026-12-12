<?php

use App\Models\Address;
use App\Models\BeautyProfile;
use App\Models\DeviceToken;
use App\Models\Order;
use App\Models\SkinType;
use App\Models\User;
use App\Services\Push\PushTopics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/PushTestHelpers.php';

uses(RefreshDatabase::class);

const TOKEN_A = 'device-token-aaaaaaaaaaaaaaaaaaaaaaaa';

function topicsOf(string $token): array
{
    return collect(DeviceToken::where('token', $token)->firstOrFail()->subscribedTopics())->sort()->values()->all();
}

test('a signed-out app registers as a guest and joins the base topics', function () {
    fakeFirebaseCredentials();
    fakeFcm();

    $this->postJson('/api/app/devices', ['token' => TOKEN_A, 'platform' => 'android', 'locale' => 'ar'])
        ->assertOk()
        ->assertJsonPath('data.signed_in', false);

    expect(topicsOf(TOKEN_A))->toBe(['all', 'guests', 'lang_ar']);
});

test('a signed-in customer gets order, care, region and language topics', function () {
    fakeFirebaseCredentials();
    fakeFcm();

    $user = User::factory()->create();
    Address::factory()->create(['user_id' => $user->id, 'name' => 'البيت', 'details' => 'مدينة نصر، القاهرة', 'latitude' => null, 'longitude' => null]);
    Order::factory()->create(['user_id' => $user->id, 'status' => 'COMPLETED']);
    Order::factory()->create(['user_id' => $user->id, 'status' => 'PENDING']);
    BeautyProfile::create(['user_id' => $user->id, 'skin_type_id' => SkinType::factory()->create()->id]);

    Sanctum::actingAs($user);
    $this->postJson('/api/app/devices', ['token' => TOKEN_A, 'locale' => 'en'])
        ->assertOk()
        ->assertJsonPath('data.signed_in', true);

    expect(topicsOf(TOKEN_A))->toBe(['all', 'buyers', 'care_skin', 'lang_en', 'region_cairo', 'registered', 'repeat_buyers']);
});

test('signing out moves the device back to guest topics', function () {
    fakeFirebaseCredentials();
    fakeFcm();
    $user = User::factory()->create();

    Sanctum::actingAs($user);
    $this->postJson('/api/app/devices', ['token' => TOKEN_A])->assertOk();
    expect(topicsOf(TOKEN_A))->toBe(['all', 'lang_ar', 'no_orders', 'registered']);

    // Signed out: same token, no bearer.
    app('auth')->forgetGuards();
    $this->app->forgetScopedInstances();
    $this->postJson('/api/app/devices', ['token' => TOKEN_A])->assertOk();

    expect(topicsOf(TOKEN_A))->toBe(['all', 'guests', 'lang_ar'])
        ->and(fcmTopicCalls('batchRemove'))->toContain('registered', 'no_orders');
});

test('placing a first order moves the customer from no_orders to buyers', function () {
    fakeFirebaseCredentials();
    fakeFcm();
    $user = User::factory()->create();
    DeviceToken::create(['user_id' => $user->id, 'token' => TOKEN_A]);
    app(\App\Services\Push\TopicSyncService::class)->syncUser($user->id);
    expect(topicsOf(TOKEN_A))->toContain('no_orders');

    $this->app->forgetScopedInstances();
    Order::factory()->create(['user_id' => $user->id, 'status' => 'PENDING']);

    expect(topicsOf(TOKEN_A))->toContain('buyers')->not->toContain('no_orders');
});

test('canceled orders do not count as buying', function () {
    fakeFirebaseCredentials();
    fakeFcm();
    $user = User::factory()->create();
    Order::factory()->create(['user_id' => $user->id, 'status' => 'CANCELED']);

    Sanctum::actingAs($user);
    $this->postJson('/api/app/devices', ['token' => TOKEN_A])->assertOk();

    expect(topicsOf(TOKEN_A))->toContain('no_orders')->not->toContain('buyers');
});

test('a token FCM says is dead is deleted', function () {
    fakeFirebaseCredentials();
    fakeFcm(deadTokens: [TOKEN_A]);

    $this->postJson('/api/app/devices', ['token' => TOKEN_A])->assertOk();

    expect(DeviceToken::where('token', TOKEN_A)->exists())->toBeFalse();
});

test('without Firebase credentials devices are stored but nothing is sent to FCM', function () {
    config()->set('services.fcm.credentials', null);
    Http::fake();

    $this->postJson('/api/app/devices', ['token' => TOKEN_A])->assertOk();

    expect(DeviceToken::where('token', TOKEN_A)->exists())->toBeTrue()
        ->and(topicsOf(TOKEN_A))->toBe([]);
    Http::assertNothingSent();
});

test('removing a device unsubscribes it and deletes it', function () {
    fakeFirebaseCredentials();
    fakeFcm();
    $this->postJson('/api/app/devices', ['token' => TOKEN_A])->assertOk();

    $this->deleteJson('/api/app/devices', ['token' => TOKEN_A])->assertNoContent();
    app()->terminate();

    expect(DeviceToken::where('token', TOKEN_A)->exists())->toBeFalse()
        ->and(fcmTopicCalls('batchRemove'))->toContain('all', 'guests', 'lang_ar');
});

test('device registration validates the token', function () {
    $this->postJson('/api/app/devices', ['token' => 'short'])->assertJsonValidationErrors('token');
    $this->postJson('/api/app/devices', ['token' => TOKEN_A, 'locale' => 'fr'])->assertJsonValidationErrors('locale');
});

test('the topic prefix is used on FCM but not stored', function () {
    fakeFirebaseCredentials();
    config()->set('services.fcm.topic_prefix', 'staging_');
    fakeFcm();

    $this->postJson('/api/app/devices', ['token' => TOKEN_A])->assertOk();

    expect(fcmTopicCalls('batchAdd'))->toContain('staging_all', 'staging_guests')
        ->and(topicsOf(TOKEN_A))->toBe(['all', 'guests', 'lang_ar']);
});

test('regions are read from the address text, then the map pin', function (array $attrs, string $region) {
    $address = new Address($attrs + ['name' => null, 'details' => null, 'latitude' => null, 'longitude' => null]);

    expect(PushTopics::regionOf($address))->toBe($region);
})->with([
    [['details' => 'شارع عباس العقاد، مدينة نصر'], 'cairo'],
    [['details' => 'التجمع الخامس'], 'cairo'],
    [['details' => 'الشيخ زايد، القاهرة'], 'giza'],
    [['details' => 'فيصل - الجيزة'], 'giza'],
    [['details' => 'سموحة، الإسكندرية'], 'alexandria'],
    [['details' => 'Smouha, Alexandria'], 'alexandria'],
    [['details' => 'Maadi, Cairo'], 'cairo'],
    [['details' => 'شارع الجمهورية، المنصورة'], 'other'],
    [['details' => 'عمارة 5', 'latitude' => 30.06, 'longitude' => 31.33], 'cairo'],
    [['details' => 'عمارة 5', 'latitude' => 30.01, 'longitude' => 31.13], 'giza'],
    [['details' => 'عمارة 5', 'latitude' => 31.21, 'longitude' => 29.95], 'alexandria'],
    [['details' => 'عمارة 5', 'latitude' => 0, 'longitude' => 0], 'other'],
]);
