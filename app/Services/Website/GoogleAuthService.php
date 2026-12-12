<?php

namespace App\Services\Website;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class GoogleAuthService
{
    public const TOKENINFO_URL = 'https://oauth2.googleapis.com/tokeninfo';

    private const VALID_ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    /**
     * Signs in (or signs up) the owner of a Google ID token.
     *
     * @return array{user: User, token: string, is_new_user: bool}
     *
     * @throws AuthenticationException when the token is not a valid Google ID token for this app
     * @throws RuntimeException when GOOGLE_CLIENT_ID is not configured
     */
    public function authenticate(string $idToken): array
    {
        $claims = $this->verify($idToken);

        $googleId = (string) $claims['sub'];
        $email = Str::lower((string) $claims['email']);
        $isNewUser = false;

        $user = DB::transaction(function () use ($claims, $googleId, $email, &$isNewUser) {
            $user = User::where('google_id', $googleId)->first();

            if (! $user) {
                $user = User::where('email', $email)->first();

                if ($user) {
                    // Another Google account already owns this user: don't silently re-link it.
                    if ($user->google_id && $user->google_id !== $googleId) {
                        throw new AuthenticationException(__('website/auth.google_invalid_token'));
                    }

                    // Google verified the email, so the person owns this account: link it.
                    $user->forceFill([
                        'google_id' => $googleId,
                        'email_verified_at' => $user->email_verified_at ?? now(),
                    ])->save();
                } else {
                    $user = new User([
                        'name' => $this->nameFrom($claims, $email),
                        'email' => $email,
                        // Random and never shown: the user signs in with Google, and can set a real
                        // password through password reset.
                        'password' => Hash::make(Str::random(40)),
                    ]);
                    $user->forceFill([
                        'google_id' => $googleId,
                        'email_verified_at' => now(),
                    ])->save();
                    $isNewUser = true;
                }
            }

            return $user;
        });

        if ($isNewUser) {
            // Same event as a normal sign-up, so listeners (e.g. the welcome email) run for Google sign-ups too.
            event(new Registered($user));
        }

        return [
            'user' => $user,
            'token' => $user->createToken('auth_token')->plainTextToken,
            'is_new_user' => $isNewUser,
        ];
    }

    /**
     * Verifies the token with Google's tokeninfo endpoint and returns its claims.
     *
     * @return array<string, mixed>
     */
    private function verify(string $idToken): array
    {
        $clientId = config('services.google.client_id');

        if (empty($clientId)) {
            throw new RuntimeException('GOOGLE_CLIENT_ID is not configured.');
        }

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->get(self::TOKENINFO_URL, ['id_token' => $idToken]);
        } catch (Throwable $e) {
            Log::warning('Google tokeninfo request failed', ['error' => $e->getMessage()]);

            throw new AuthenticationException(__('website/auth.google_invalid_token'));
        }

        $claims = $response->successful() ? $response->json() : null;

        $valid = is_array($claims)
            && ($claims['aud'] ?? null) === $clientId
            && in_array($claims['iss'] ?? null, self::VALID_ISSUERS, true)
            && in_array($claims['email_verified'] ?? null, [true, 'true'], true)
            && ! empty($claims['sub'])
            && filter_var($claims['email'] ?? null, FILTER_VALIDATE_EMAIL)
            && is_numeric($claims['exp'] ?? null)
            && (int) $claims['exp'] > now()->timestamp;

        if (! $valid) {
            throw new AuthenticationException(__('website/auth.google_invalid_token'));
        }

        return $claims;
    }

    private function nameFrom(array $claims, string $email): string
    {
        $name = trim((string) ($claims['name'] ?? ''));

        if ($name === '') {
            $name = trim(($claims['given_name'] ?? '').' '.($claims['family_name'] ?? ''));
        }

        return Str::limit($name !== '' ? $name : Str::before($email, '@'), 255, '');
    }
}
