<?php

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

use function Pest\Laravel\postJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['mail.store.queue' => false, 'mail.store.frontend_url' => 'https://safsafah.com']);
    Mail::fake();
});

test('forgot password by email sends a reset link to the account email', function () {
    $user = User::factory()->create(['email' => 'mona@gmail.com']);

    postJson('/api/auth/forgot-password', ['email' => 'mona@gmail.com', 'locale' => 'en'])->assertOk();

    Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($user) {
        return $mail->hasTo('mona@gmail.com')
            && $mail->lang === 'en'
            && str_starts_with($mail->url, 'https://safsafah.com/en/reset-password?token=')
            && str_contains($mail->url, 'email='.urlencode($user->email));
    });
    expect(DB::table('password_reset_tokens')->where('email', 'mona@gmail.com')->exists())->toBeTrue();
});

test('forgot password by mobile sends the link to the email on that account', function () {
    User::factory()->create(['email' => 'sara@gmail.com', 'mobile' => '01012345678']);

    postJson('/api/auth/forgot-password', ['mobile' => '01012345678'])->assertOk();

    Mail::assertSent(PasswordResetMail::class, fn (PasswordResetMail $mail) => $mail->hasTo('sara@gmail.com') && $mail->lang === 'ar');
});

test('forgot password gives the same answer for unknown and placeholder accounts and sends nothing', function () {
    User::factory()->create(['email' => '01099998888@guest.safsafah.com', 'mobile' => '01099998888']);

    $known = postJson('/api/auth/forgot-password', ['mobile' => '01099998888'])->assertOk()->json('message');
    $unknown = postJson('/api/auth/forgot-password', ['email' => 'nobody@gmail.com'])->assertOk()->json('message');

    expect($known)->toBe($unknown);
    Mail::assertNothingSent();
});

test('a second request inside the throttle window sends no second email', function () {
    User::factory()->create(['email' => 'mona@gmail.com']);

    postJson('/api/auth/forgot-password', ['email' => 'mona@gmail.com'])->assertOk();
    postJson('/api/auth/forgot-password', ['email' => 'mona@gmail.com'])->assertOk();

    Mail::assertSent(PasswordResetMail::class, 1);
});

test('forgot password is rate limited', function () {
    foreach (range(1, 5) as $i) {
        postJson('/api/auth/forgot-password', ['email' => "a{$i}@gmail.com"])->assertOk();
    }

    postJson('/api/auth/forgot-password', ['email' => 'a6@gmail.com'])->assertStatus(429);
});

test('reset password with a valid token changes the password and signs out other sessions', function () {
    $user = User::factory()->create(['email' => 'mona@gmail.com', 'password' => Hash::make('old-pass')]);
    $user->createToken('auth_token');
    $token = Password::broker()->createToken($user);

    postJson('/api/auth/reset-password', [
        'email' => 'mona@gmail.com',
        'token' => $token,
        'password' => 'new-pass-1',
        'password_confirmation' => 'new-pass-1',
    ])->assertOk();

    $user->refresh();
    expect(Hash::check('new-pass-1', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->where('email', 'mona@gmail.com')->exists())->toBeFalse();

    postJson('/api/auth/login', ['email' => 'mona@gmail.com', 'password' => 'new-pass-1'])->assertOk();
});

test('reset password refuses a wrong or used token', function () {
    $user = User::factory()->create(['email' => 'mona@gmail.com', 'password' => Hash::make('old-pass')]);
    $token = Password::broker()->createToken($user);

    $payload = ['email' => 'mona@gmail.com', 'password' => 'new-pass-1', 'password_confirmation' => 'new-pass-1'];

    postJson('/api/auth/reset-password', $payload + ['token' => 'wrong'])->assertStatus(422);
    postJson('/api/auth/reset-password', $payload + ['token' => $token])->assertOk();
    postJson('/api/auth/reset-password', $payload + ['token' => $token])->assertStatus(422);
});

test('reset password refuses an expired token', function () {
    $user = User::factory()->create(['email' => 'mona@gmail.com']);
    $token = Password::broker()->createToken($user);
    DB::table('password_reset_tokens')->update(['created_at' => now()->subMinutes(61)]);

    postJson('/api/auth/reset-password', [
        'email' => 'mona@gmail.com',
        'token' => $token,
        'password' => 'new-pass-1',
        'password_confirmation' => 'new-pass-1',
    ])->assertStatus(422);
});

test('reset password needs a matching confirmation', function () {
    postJson('/api/auth/reset-password', [
        'email' => 'mona@gmail.com',
        'token' => 'x',
        'password' => 'new-pass-1',
        'password_confirmation' => 'other',
    ])->assertStatus(422)->assertJsonValidationErrors('password');
});
