<?php

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

const GOOGLE_TEST_CLIENT_ID = 'test-client-id.apps.googleusercontent.com';

beforeEach(function () {
    config(['services.google.client_id' => GOOGLE_TEST_CLIENT_ID]);
});

function googleClaims(array $overrides = []): array
{
    return array_merge([
        'iss' => 'https://accounts.google.com',
        'aud' => GOOGLE_TEST_CLIENT_ID,
        'sub' => '1234567890',
        'email' => 'sara@gmail.com',
        'email_verified' => 'true',
        'name' => 'Sara Ahmed',
        'exp' => (string) (time() + 3600),
    ], $overrides);
}

function fakeTokeninfo(array $claims, int $status = 200): void
{
    Http::fake([
        'oauth2.googleapis.com/tokeninfo*' => Http::response($claims, $status),
    ]);
}

test('a valid token for a new email creates a verified user', function () {
    fakeTokeninfo(googleClaims());

    $response = postJson('/api/auth/google', ['credential' => 'id-token']);

    $response->assertOk()
        ->assertJsonPath('is_new_user', true)
        ->assertJsonPath('user.email', 'sara@gmail.com')
        ->assertJsonPath('user.name', 'Sara Ahmed')
        ->assertJsonPath('user.mobile', null)
        ->assertJsonStructure(['token', 'is_new_user', 'user' => ['id', 'name', 'email', 'mobile', 'points']]);

    $user = User::where('email', 'sara@gmail.com')->first();
    expect($user->google_id)->toBe('1234567890')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->tokens()->count())->toBe(1);

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://oauth2.googleapis.com/tokeninfo')
        && $request['id_token'] === 'id-token');
});

test('a valid token for an existing email links the account', function () {
    $existing = User::factory()->create(['email' => 'sara@gmail.com', 'mobile' => '01012345678']);
    fakeTokeninfo(googleClaims(['email' => 'Sara@Gmail.com']));

    $response = postJson('/api/auth/google', ['credential' => 'id-token']);

    $response->assertOk()
        ->assertJsonPath('is_new_user', false)
        ->assertJsonPath('user.id', $existing->id)
        ->assertJsonPath('user.mobile', '01012345678');

    expect($existing->fresh()->google_id)->toBe('1234567890')
        ->and(User::count())->toBe(1);
});

test('a google sign-up fires Registered, a google sign-in does not', function () {
    Event::fake([Registered::class]);
    fakeTokeninfo(googleClaims());

    postJson('/api/auth/google', ['credential' => 'id-token'])->assertOk();
    postJson('/api/auth/google', ['credential' => 'id-token'])->assertOk()->assertJsonPath('is_new_user', false);

    Event::assertDispatchedTimes(Registered::class, 1);
});

test('a returning google user is found by google id', function () {
    $existing = User::factory()->create(['email' => 'old@gmail.com']);
    $existing->forceFill(['google_id' => '1234567890'])->save();
    fakeTokeninfo(googleClaims(['email' => 'new@gmail.com']));

    postJson('/api/auth/google', ['credential' => 'id-token'])
        ->assertOk()
        ->assertJsonPath('is_new_user', false)
        ->assertJsonPath('user.id', $existing->id);

    expect(User::count())->toBe(1);
});

test('an email already linked to another google account is rejected', function () {
    $existing = User::factory()->create(['email' => 'sara@gmail.com']);
    $existing->forceFill(['google_id' => 'someone-else'])->save();
    fakeTokeninfo(googleClaims());

    postJson('/api/auth/google', ['credential' => 'id-token'])->assertStatus(401);

    expect($existing->fresh()->google_id)->toBe('someone-else');
});

test('a token for another client id is rejected', function () {
    fakeTokeninfo(googleClaims(['aud' => 'another-app.apps.googleusercontent.com']));

    postJson('/api/auth/google', ['credential' => 'id-token'])
        ->assertStatus(401)
        ->assertJsonMissingPath('token');

    expect(User::count())->toBe(0);
});

test('a token with a wrong issuer is rejected', function () {
    fakeTokeninfo(googleClaims(['iss' => 'https://evil.example.com']));

    postJson('/api/auth/google', ['credential' => 'id-token'])->assertStatus(401);
});

test('a token with an unverified email is rejected', function () {
    fakeTokeninfo(googleClaims(['email_verified' => 'false']));

    postJson('/api/auth/google', ['credential' => 'id-token'])->assertStatus(401);

    expect(User::count())->toBe(0);
});

test('an expired token is rejected', function () {
    fakeTokeninfo(googleClaims(['exp' => (string) (time() - 10)]));

    postJson('/api/auth/google', ['credential' => 'id-token'])->assertStatus(401);
});

test('a tokeninfo failure is rejected', function () {
    fakeTokeninfo(['error' => 'invalid_token', 'error_description' => 'Invalid Value'], 400);

    postJson('/api/auth/google', ['credential' => 'bad-token'])->assertStatus(401);

    expect(User::count())->toBe(0);
});

test('a tokeninfo connection error is rejected', function () {
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

    postJson('/api/auth/google', ['credential' => 'id-token'])->assertStatus(401);
});

test('the credential is required', function () {
    Http::fake();

    postJson('/api/auth/google', [])->assertStatus(422)->assertJsonValidationErrors(['credential']);

    Http::assertNothingSent();
});

test('google sign-in is unavailable without a client id', function () {
    config(['services.google.client_id' => null]);
    Http::fake();

    postJson('/api/auth/google', ['credential' => 'id-token'])->assertStatus(503);

    Http::assertNothingSent();
});

test('the endpoint is rate limited', function () {
    fakeTokeninfo(googleClaims(['aud' => 'wrong']));

    foreach (range(1, 20) as $i) {
        postJson('/api/auth/google', ['credential' => 'id-token'])->assertStatus(401);
    }

    postJson('/api/auth/google', ['credential' => 'id-token'])->assertStatus(429);
});
