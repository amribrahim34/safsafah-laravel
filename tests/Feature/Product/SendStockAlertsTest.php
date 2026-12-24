<?php

use App\Mail\BackInStockMail;
use App\Models\DeviceToken;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use App\Services\StockAlertSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../Push/PushTestHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    fakeFirebaseCredentials();
});

function alertFor(Product $product, array $data = []): StockAlert
{
    return StockAlert::create(array_merge(['product_id' => $product->id, 'email' => 'buyer@gmail.com'], $data));
}

/** @return list<array<string, mixed>> */
function stockPushes(): array
{
    return Http::recorded()
        ->filter(fn ($pair) => str_contains($pair[0]->url(), 'fcm.googleapis.com'))
        ->map(fn ($pair) => $pair[0]['message'])->values()->all();
}

it('emails and pushes once when the product is available again', function () {
    fakeFcm();
    $alert = alertFor(Product::factory()->create(), ['device_token' => 'tok-guest']);

    $this->artisan('stock-alerts:send')->assertSuccessful();
    $this->artisan('stock-alerts:send')->assertSuccessful();

    Mail::assertSent(BackInStockMail::class, 1);
    Mail::assertSent(BackInStockMail::class, fn ($mail) => $mail->hasTo('buyer@gmail.com'));
    expect(stockPushes())->toHaveCount(1)->and($alert->fresh()->notified_at)->not->toBeNull();
});

it('sends nothing while the product is unavailable', function () {
    fakeFcm();
    $alert = alertFor(Product::factory()->create(['is_available' => false]), ['device_token' => 'tok']);

    app(StockAlertSender::class)->sendDue();

    Mail::assertNothingSent();
    expect(stockPushes())->toBeEmpty()->and($alert->fresh()->notified_at)->toBeNull();
});

it('writes the email in the shopper language with a link to the product', function (string $locale, string $subject) {
    $product = Product::factory()->create(['name_en' => 'Glow Serum', 'name_ar' => 'سيروم النضارة', 'slug_en' => 'glow-serum', 'slug_ar' => 'سيروم']);
    $mail = new BackInStockMail(alertFor($product, ['locale' => $locale]));
    $slug = $locale === 'en' ? 'glow-serum' : 'سيروم';

    $mail->assertHasSubject($subject);
    $mail->assertSeeInHtml("https://safsafah.com/{$locale}/product/{$slug}");
})->with([
    ['en', 'Glow Serum is back in stock — Safsafah'],
    ['ar', 'سيروم النضارة رجع متوفر — صفصافة'],
]);

it('pushes to the saved device and the account devices, each once', function () {
    fakeFcm();
    $user = User::factory()->create(['email' => 'me@gmail.com']);
    DeviceToken::create(['user_id' => $user->id, 'token' => 'tok-phone', 'locale' => 'ar']);
    $product = Product::factory()->create(['slug_en' => 'glow-serum']);
    alertFor($product, ['user_id' => $user->id, 'email' => null, 'device_token' => 'tok-phone']);

    app(StockAlertSender::class)->sendDue();

    expect(stockPushes())->toHaveCount(1)
        ->and(stockPushes()[0]['data']['link'])->toBe('/products/glow-serum')
        ->and(stockPushes()[0]['notification']['title'])->toBe('رجع متوفر');
    Mail::assertNothingSent();
});

it('leaves mobile-only and contacted requests alone', function () {
    fakeFcm();
    $product = Product::factory()->create();
    $mobileOnly = alertFor($product, ['email' => null, 'mobile' => '01012345678']);
    alertFor($product, ['contacted_at' => now()]);

    app(StockAlertSender::class)->sendDue();

    Mail::assertNothingSent();
    expect($mobileOnly->fresh()->notified_at)->toBeNull();
});

it('tries once and carries on when a send fails', function () {
    Http::fake(['*' => Http::response('down', 500)]);
    $product = Product::factory()->create();
    alertFor($product, ['email' => 'first@gmail.com']);
    alertFor($product, ['email' => 'second@gmail.com']);
    Mail::shouldReceive('to')->twice()->andThrow(new RuntimeException('smtp down'));

    app(StockAlertSender::class)->sendDue();
    app(StockAlertSender::class)->sendDue();

    expect(StockAlert::whereNull('notified_at')->count())->toBe(0);
});

it('is not starved by requests it cannot reach', function () {
    fakeFcm();
    $product = Product::factory()->create();
    foreach (range(1, 3) as $i) {
        alertFor($product, ['email' => null, 'mobile' => '01012345678']);
    }
    alertFor($product);

    app(StockAlertSender::class)->sendDue(1);

    Mail::assertSent(BackInStockMail::class, 1);
});

it('keeps push-only requests waiting while FCM is not configured', function () {
    config()->set('services.fcm.credentials', null);
    app()->forgetInstance(\App\Services\Push\FcmClient::class);
    $product = Product::factory()->create();
    $pushOnly = alertFor($product, ['email' => null, 'device_token' => 'tok']);
    $withEmail = alertFor($product, ['device_token' => 'tok2']);

    app(StockAlertSender::class)->sendDue();

    Mail::assertSent(BackInStockMail::class, 1);
    expect($pushOnly->fresh()->notified_at)->toBeNull()->and($withEmail->fresh()->notified_at)->not->toBeNull();
});
