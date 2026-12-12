<?php

use App\Models\Admin;
use App\Models\DeviceToken;
use App\Models\DeviceTokenTopic;
use App\Models\PushNotification;
use App\Models\User;
use App\Services\Push\PushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/PushTestHelpers.php';

uses(RefreshDatabase::class);

function deviceWithTopics(?int $userId, array $topics, ?string $token = null): DeviceToken
{
    $device = DeviceToken::create(['user_id' => $userId, 'token' => $token ?? 'tok-'.uniqid().str_repeat('x', 20)]);
    foreach ($topics as $topic) {
        DeviceTokenTopic::create(['device_token_id' => $device->id, 'topic' => $topic]);
    }

    return $device;
}

function lastFcmMessage(): array
{
    $pair = Http::recorded()->filter(fn ($p) => str_contains($p[0]->url(), 'fcm.googleapis.com'))->last();

    return $pair[0]['message'];
}

test('push admin endpoints require an admin', function (string $method, string $uri) {
    $this->json($method, $uri)->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());
    $this->json($method, $uri)->assertForbidden();
})->with([
    ['GET', '/api/admin/push-notifications'],
    ['POST', '/api/admin/push-notifications'],
    ['GET', '/api/admin/push-notifications/topics'],
    ['POST', '/api/admin/push-notifications/estimate'],
]);

test('topics list shows labels, device counts and whether FCM is configured', function () {
    fakeFirebaseCredentials();
    deviceWithTopics(null, ['all', 'guests']);
    deviceWithTopics(User::factory()->create()->id, ['all', 'buyers']);
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $response = $this->getJson('/api/admin/push-notifications/topics')->assertOk()
        ->assertJsonPath('meta.configured', true)
        ->assertJsonPath('meta.devices', 2)
        ->assertJsonPath('meta.signed_in_devices', 1);

    $topics = collect($response->json('data'))->keyBy('key');
    expect($topics['all']['devices'])->toBe(2)
        ->and($topics['buyers']['devices'])->toBe(1)
        ->and($topics['region_cairo']['devices'])->toBe(0)
        ->and($topics['buyers']['label_ar'])->toBe('اشتروا قبل كده');
});

test('an admin sends to one topic and it is logged', function () {
    fakeFirebaseCredentials();
    fakeFcm();
    deviceWithTopics(null, ['all']);
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['*']);

    $this->postJson('/api/admin/push-notifications', [
        'target' => 'topic',
        'topic' => 'all',
        'title' => 'خصم 20%',
        'body' => 'على كل منتجات البشرة النهارده بس',
        'link' => '/products/123',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'sent')
        ->assertJsonPath('data.audience_estimate', 1)
        ->assertJsonPath('data.target_type', 'topic');

    $message = lastFcmMessage();
    expect($message['topic'])->toBe('all')
        ->and($message['notification'])->toBe(['title' => 'خصم 20%', 'body' => 'على كل منتجات البشرة النهارده بس'])
        ->and($message['data'])->toBe(['link' => '/products/123'])
        ->and($message['android']['notification']['channel_id'])->toBe(PushSender::ANDROID_CHANNEL);

    expect(PushNotification::sole()->admin_id)->toBe($admin->id);
});

test('an admin combines topics into an FCM condition', function () {
    fakeFirebaseCredentials();
    fakeFcm();
    deviceWithTopics(null, ['buyers', 'region_cairo', 'lang_ar']);
    deviceWithTopics(null, ['buyers', 'region_cairo', 'lang_en']);
    deviceWithTopics(null, ['buyers', 'region_giza', 'lang_ar']);
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $this->postJson('/api/admin/push-notifications', [
        'target' => 'topics',
        'topics' => ['buyers', 'region_cairo'],
        'match' => 'all',
        'exclude_topics' => ['lang_en'],
        'title' => 'x',
        'body' => 'y',
    ])->assertCreated()->assertJsonPath('data.audience_estimate', 1);

    expect(lastFcmMessage()['condition'])
        ->toBe("'buyers' in topics && 'region_cairo' in topics && !('lang_en' in topics)");
});

test('any-of conditions are grouped before exclusions', function () {
    expect(PushSender::condition(['region_cairo', 'region_giza'], 'any', ['buyers']))
        ->toBe("('region_cairo' in topics || 'region_giza' in topics) && !('buyers' in topics)");
});

test('condition targets are limited to five topics and no overlap', function () {
    fakeFirebaseCredentials();
    Sanctum::actingAs(Admin::factory()->create(), ['*']);
    $base = ['target' => 'topics', 'title' => 'x', 'body' => 'y'];

    $this->postJson('/api/admin/push-notifications', $base + [
        'topics' => ['all', 'buyers', 'lang_ar', 'region_cairo'],
        'exclude_topics' => ['care_hair', 'care_skin'],
    ])->assertJsonValidationErrors('topics');

    $this->postJson('/api/admin/push-notifications', $base + [
        'topics' => ['buyers'], 'exclude_topics' => ['buyers'],
    ])->assertJsonValidationErrors('exclude_topics');

    $this->postJson('/api/admin/push-notifications', $base + ['topics' => ['nope']])
        ->assertJsonValidationErrors('topics.0');
});

test('an admin sends to one customer: every device, dead tokens removed', function () {
    fakeFirebaseCredentials();
    $user = User::factory()->create();
    deviceWithTopics($user->id, [], 'good-token-xxxxxxxxxxxxxxxxxxxx');
    deviceWithTopics($user->id, [], 'dead-token-xxxxxxxxxxxxxxxxxxxx');
    fakeFcm(unregisteredTokens: ['dead-token-xxxxxxxxxxxxxxxxxxxx']);
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $this->postJson('/api/admin/push-notifications', [
        'target' => 'user', 'user_id' => $user->id, 'title' => 'طلبك اتشحن', 'body' => 'هيوصلك بكرة',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'partial')
        ->assertJsonPath('data.success_count', 1)
        ->assertJsonPath('data.failure_count', 1)
        ->assertJsonPath('data.user.id', $user->id);

    expect(DeviceToken::pluck('token')->all())->toBe(['good-token-xxxxxxxxxxxxxxxxxxxx']);
});

test('sending to a customer without the app is refused', function () {
    fakeFirebaseCredentials();
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $this->postJson('/api/admin/push-notifications', [
        'target' => 'user', 'user_id' => User::factory()->create()->id, 'title' => 'x', 'body' => 'y',
    ])->assertJsonValidationErrors('user_id');

    expect(PushNotification::count())->toBe(0);
});

test('sending is refused while Firebase is not configured', function () {
    config()->set('services.fcm.credentials', null);
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $this->postJson('/api/admin/push-notifications', ['target' => 'topic', 'topic' => 'all', 'title' => 'x', 'body' => 'y'])
        ->assertJsonValidationErrors('target');
});

test('a failed FCM send is logged as failed with the error', function () {
    fakeFirebaseCredentials();
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 't']),
        'fcm.googleapis.com/*' => Http::response(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => 'Bad image']], 400),
    ]);
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $this->postJson('/api/admin/push-notifications', ['target' => 'topic', 'topic' => 'all', 'title' => 'x', 'body' => 'y'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error', 'INVALID_ARGUMENT: Bad image');
});

test('an uploaded image is stored and sent with the notification', function () {
    fakeFirebaseCredentials();
    fakeFcm();
    Storage::fake('public');
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $this->post('/api/admin/push-notifications', [
        'target' => 'topic', 'topic' => 'all', 'title' => 'x', 'body' => 'y',
        'image' => UploadedFile::fake()->image('offer.jpg', 800, 400),
    ], ['Accept' => 'application/json'])->assertCreated();

    $image = lastFcmMessage()['notification']['image'];
    expect($image)->toContain('/storage/push/push-')
        ->and(Storage::disk('public')->allFiles('push'))->toHaveCount(1);
});

test('links must be https or an app path', function () {
    fakeFirebaseCredentials();
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $this->postJson('/api/admin/push-notifications', ['target' => 'topic', 'topic' => 'all', 'title' => 'x', 'body' => 'y', 'link' => 'javascript:alert(1)'])
        ->assertJsonValidationErrors('link');
});

test('estimate counts matching devices and the log lists sends newest first', function () {
    fakeFirebaseCredentials();
    deviceWithTopics(null, ['region_cairo']);
    deviceWithTopics(null, ['region_giza']);
    deviceWithTopics(null, ['region_other']);
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $this->postJson('/api/admin/push-notifications/estimate', ['target' => 'topics', 'topics' => ['region_cairo', 'region_giza'], 'match' => 'any'])
        ->assertOk()->assertJsonPath('data.devices', 2);

    PushNotification::create(['title' => 'old', 'body' => 'b', 'target_type' => 'topic', 'topic' => 'all', 'status' => 'sent']);
    PushNotification::create(['title' => 'new', 'body' => 'b', 'target_type' => 'topic', 'topic' => 'all', 'status' => 'sent']);

    $this->getJson('/api/admin/push-notifications')->assertOk()
        ->assertJsonPath('data.0.title', 'new')
        ->assertJsonPath('meta.total', 2);
});
