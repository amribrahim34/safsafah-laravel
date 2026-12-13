<?php

use App\Models\GiftWheelPrize;
use App\Models\GiftWheelSpin;
use App\Models\PromoCode;
use App\Models\Setting;
use App\Models\User;
use App\Rules\RealEmail;
use App\Services\GiftWheel\GiftWheelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/** Replaces the default slices with the given ones. */
function onlyPrizes(GiftWheelPrize ...$prizes): void
{
    GiftWheelPrize::whereNotIn('id', collect($prizes)->pluck('id'))->delete();
}

beforeEach(function () {
    RateLimiter::clear('gift-wheel:127.0.0.1');
});

test('the default slices are seeded by the migration', function () {
    $prizes = GiftWheelPrize::active()->ordered()->get();

    expect($prizes)->toHaveCount(6)
        ->and($prizes->sum('weight'))->toBe(100)
        ->and($prizes->pluck('type')->unique()->values()->all())->toBe(['percent', 'none']);
});

test('the public prize list never exposes weights', function () {
    $response = $this->getJson('/api/gift-wheel/prizes')->assertOk();

    expect($response->json('data'))->toHaveCount(6)
        ->and($response->json('data.0'))->not->toHaveKey('weight')
        ->and($response->json('meta.enabled'))->toBeTrue();
});

test('the weighted pick ignores inactive and zero-weight prizes', function () {
    $service = app(GiftWheelService::class);
    $active = GiftWheelPrize::factory()->create(['weight' => 1]);
    $inactive = GiftWheelPrize::factory()->inactive()->create(['weight' => 1000]);
    $zero = GiftWheelPrize::factory()->create(['weight' => 0]);
    $prizes = collect([$inactive, $zero, $active]);

    foreach (range(1, 50) as $i) {
        expect($service->pickPrize($prizes)->id)->toBe($active->id);
    }
});

test('the weighted pick follows the weights', function () {
    $service = app(GiftWheelService::class);
    $a = GiftWheelPrize::factory()->create(['weight' => 30]);
    $b = GiftWheelPrize::factory()->create(['weight' => 70]);
    $prizes = collect([$a, $b]);

    expect($service->pickPrize($prizes, fn () => 1)->id)->toBe($a->id)
        ->and($service->pickPrize($prizes, fn () => 30)->id)->toBe($a->id)
        ->and($service->pickPrize($prizes, fn () => 31)->id)->toBe($b->id)
        ->and($service->pickPrize($prizes, fn () => 100)->id)->toBe($b->id);
});

test('a guest without an email is rejected', function () {
    $this->postJson('/api/gift-wheel/spin', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors('email');

    expect(GiftWheelSpin::count())->toBe(0);
});

test('placeholder emails are rejected', function (string $email) {
    $this->postJson('/api/gift-wheel/spin', ['email' => $email])
        ->assertStatus(422)
        ->assertJsonValidationErrors('email');
})->with([
    'reserved domain' => 'someone@example.com',
    'test domain' => 'person@test.com',
    'no email' => 'noemail@gmail.com',
    'guest checkout dummy' => '01012345678@guest.safsafah.com',
    'reserved tld' => 'a@shop.test',
]);

test('real emails pass the placeholder check', function () {
    expect(RealEmail::isPlaceholder('sara.ahmed@gmail.com'))->toBeFalse()
        ->and(RealEmail::isPlaceholder('01012345678@guest.safsafah.com'))->toBeTrue();
});

test('a guest spin with a winning prize creates a single-use promo code', function () {
    onlyPrizes(GiftWheelPrize::factory()->create(['type' => 'percent', 'value' => 10, 'weight' => 5]));

    $response = $this->postJson('/api/gift-wheel/spin', ['email' => 'Sara.Ahmed@Gmail.com'])
        ->assertCreated()
        ->assertJsonPath('data.won', true)
        ->assertJsonPath('data.already_spun', false)
        ->assertJsonPath('data.slice_index', 0);

    $code = PromoCode::where('code', $response->json('data.code'))->firstOrFail();

    expect($code->discount)->toEqual(10)
        ->and($code->is_percent)->toBeTrue()
        ->and($code->usage_limit)->toBe(1)
        ->and($code->expiry_date->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()))->toBeTrue();

    $spin = GiftWheelSpin::sole();
    expect($spin->email)->toBe('sara.ahmed@gmail.com')
        ->and($spin->promo_code_id)->toBe($code->id)
        ->and($spin->prize_value)->toEqual(10);
});

test('a "none" prize creates no promo code', function () {
    onlyPrizes(GiftWheelPrize::factory()->none()->create());

    $this->postJson('/api/gift-wheel/spin', ['email' => 'sara@gmail.com'])
        ->assertCreated()
        ->assertJsonPath('data.won', false)
        ->assertJsonPath('data.code', null);

    expect(PromoCode::count())->toBe(0)
        ->and(GiftWheelSpin::sole()->prize_type)->toBe('none');
});

test('an email can spin once per 30 days and gets its previous result back', function () {
    onlyPrizes(GiftWheelPrize::factory()->create(['value' => 15]));

    $first = $this->postJson('/api/gift-wheel/spin', ['email' => 'sara@gmail.com'])->assertCreated();
    $second = $this->postJson('/api/gift-wheel/spin', ['email' => 'SARA@gmail.com'])
        ->assertOk()
        ->assertJsonPath('data.already_spun', true)
        ->assertJsonPath('data.code', $first->json('data.code'));

    expect($second->json('message'))->not->toBeEmpty()
        ->and(GiftWheelSpin::count())->toBe(1)
        ->and(PromoCode::count())->toBe(1);

    $this->travel(31)->days();

    $this->postJson('/api/gift-wheel/spin', ['email' => 'sara@gmail.com'])->assertCreated();
    expect(GiftWheelSpin::count())->toBe(2);
});

test('a signed-in customer spins with their account email and once per account', function () {
    onlyPrizes(GiftWheelPrize::factory()->create());
    $user = User::factory()->create(['email' => 'mona@gmail.com']);
    Sanctum::actingAs($user);

    $this->postJson('/api/gift-wheel/spin')->assertCreated();
    expect(GiftWheelSpin::sole()->only(['user_id', 'email']))->toBe(['user_id' => $user->id, 'email' => 'mona@gmail.com']);

    // Another email doesn't give the same account a second spin.
    $user->update(['email' => '01012345678@guest.safsafah.com']);
    $this->postJson('/api/gift-wheel/spin', ['email' => 'other@gmail.com'])
        ->assertOk()
        ->assertJsonPath('data.already_spun', true);

    expect(GiftWheelSpin::count())->toBe(1);
});

test('a signed-in customer with a placeholder account email must give a real one', function () {
    onlyPrizes(GiftWheelPrize::factory()->create());
    Sanctum::actingAs(User::factory()->create(['email' => '01012345678@guest.safsafah.com']));

    $this->postJson('/api/gift-wheel/spin')->assertStatus(422)->assertJsonValidationErrors('email');
    $this->postJson('/api/gift-wheel/spin', ['email' => 'real.person@yahoo.com'])->assertCreated();

    expect(GiftWheelSpin::sole()->email)->toBe('real.person@yahoo.com');
});

test('spins are throttled per IP', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/gift-wheel/spin', ['email' => "user{$i}@gmail.com"])->assertSuccessful();
    }

    $this->postJson('/api/gift-wheel/spin', ['email' => 'user6@gmail.com'])->assertStatus(429);
});

test('the wheel cannot be spun when switched off, and settings say so', function () {
    Setting::create(['gift_wheel_enabled' => false]);

    $this->getJson('/api/settings')->assertJsonPath('data.gift_wheel_enabled', false);
    $this->getJson('/api/gift-wheel/prizes')->assertJsonPath('meta.enabled', false)->assertJsonCount(0, 'data');
    $this->postJson('/api/gift-wheel/spin', ['email' => 'sara@gmail.com'])->assertForbidden();
});

test('the wheel is on by default in the public settings', function () {
    Setting::create([]);

    $this->getJson('/api/settings')->assertJsonPath('data.gift_wheel_enabled', true);
});

test('a used or expired code is not handed out again', function (array $change, string $status) {
    onlyPrizes(GiftWheelPrize::factory()->create(['value' => 15]));
    $this->postJson('/api/gift-wheel/spin', ['email' => 'sara@gmail.com'])->assertCreated();

    PromoCode::sole()->update($change);

    $this->postJson('/api/gift-wheel/spin', ['email' => 'sara@gmail.com'])
        ->assertOk()
        ->assertJsonPath('data.already_spun', true)
        ->assertJsonPath('data.code_status', $status)
        ->assertJsonPath('data.code', null);
})->with([
    'used' => [['times_used' => 1], 'used'],
    'expired' => [['expiry_date' => '2020-01-01'], 'expired'],
]);
