<?php

use App\Events\OrderCreated;
use App\Events\OrderStatusChanged;
use App\Models\DeviceToken;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/PushTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    fakeFirebaseCredentials();
});

function orderOfUserWithDevices(array $devices = ['tok-ar' => 'ar']): Order
{
    $user = User::factory()->create();
    foreach ($devices as $token => $locale) {
        DeviceToken::create(['user_id' => $user->id, 'token' => $token, 'locale' => $locale]);
    }

    return Order::factory()->create(['user_id' => $user->id]);
}

/** @return array<string, array<string, mixed>> FCM messages sent, keyed by device token. */
function orderPushes(): array
{
    app()->terminate();

    return Http::recorded()
        ->filter(fn ($pair) => str_contains($pair[0]->url(), 'fcm.googleapis.com'))
        ->mapWithKeys(fn ($pair) => [$pair[0]['message']['token'] => $pair[0]['message']])
        ->all();
}

it('pushes to the customer devices when an order is received, in each device language', function () {
    fakeFcm();
    $order = orderOfUserWithDevices(['tok-ar' => 'ar', 'tok-en' => 'en']);

    OrderCreated::dispatch($order);
    $sent = orderPushes();

    expect($sent)->toHaveCount(2)
        ->and($sent['tok-ar']['notification']['title'])->toBe('استلمنا طلبك')
        ->and($sent['tok-en']['notification']['title'])->toBe('We got your order')
        ->and($sent['tok-en']['notification']['body'])->toContain("#{$order->id}")
        ->and($sent['tok-en']['data']['link'])->toBe('/account');
});

it('pushes for the statuses a customer cares about', function (string $status, string $title) {
    fakeFcm();
    $order = orderOfUserWithDevices();

    OrderStatusChanged::dispatch($order, 'PENDING', $status);

    expect(orderPushes()['tok-ar']['notification']['title'])->toBe($title);
})->with([
    ['CONFIRMED', 'تم تأكيد طلبك'],
    ['SHIPPED', 'طلبك اتشحن'],
    ['COMPLETED', 'طلبك وصل'],
    ['CANCELED', 'تم إلغاء طلبك'],
    ['REFUNDED', 'تم الاسترداد'],
]);

it('stays quiet for internal statuses and unchanged statuses', function (string $old, string $new) {
    fakeFcm();

    OrderStatusChanged::dispatch(orderOfUserWithDevices(), $old, $new);

    expect(orderPushes())->toBeEmpty();
})->with([['PENDING', 'PROCESSING'], ['PENDING', 'ON_HOLD'], ['SHIPPED', 'SHIPPED']]);

it('sends nothing without a device or without Firebase', function () {
    fakeFcm();
    OrderCreated::dispatch(orderOfUserWithDevices([]));
    expect(orderPushes())->toBeEmpty();

    config()->set('services.fcm.credentials', null);
    app()->forgetInstance(\App\Services\Push\FcmClient::class);
    OrderCreated::dispatch(orderOfUserWithDevices());
    expect(orderPushes())->toBeEmpty();
});

it('survives an FCM failure and deletes an unregistered token', function () {
    fakeFcm(unregisteredTokens: ['tok-dead']);

    OrderCreated::dispatch(orderOfUserWithDevices(['tok-dead' => 'ar']));
    app()->terminate();

    expect(DeviceToken::where('token', 'tok-dead')->exists())->toBeFalse();
});

it('does not break the order when FCM is unreachable', function () {
    Http::fake(['*' => Http::response('down', 500)]);

    OrderCreated::dispatch(orderOfUserWithDevices());
    app()->terminate();

    expect(DeviceToken::count())->toBe(1);
});
