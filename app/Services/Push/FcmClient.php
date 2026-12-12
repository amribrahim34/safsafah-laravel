<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Thin Firebase Cloud Messaging client (HTTP v1 send + server-side topic management),
 * authenticated with a service account key. No SDK needed: the OAuth token is a signed JWT.
 *
 * Topic names passed in here are already prefixed (see PushTopics::fcmName()).
 */
class FcmClient
{
    private const SCOPES = 'https://www.googleapis.com/auth/firebase.messaging https://www.googleapis.com/auth/cloud-platform';

    private const IID_URL = 'https://iid.googleapis.com/iid/v1';

    /** Topic management takes at most 1000 tokens per call. */
    private const IID_BATCH = 1000;

    private ?array $credentials = null;

    private bool $credentialsLoaded = false;

    public function isConfigured(): bool
    {
        $c = $this->credentials();

        return $c !== null && $this->projectId() !== null;
    }

    /**
     * Send one message (HTTP v1). $target is ['topic' => ...], ['condition' => ...] or ['token' => ...].
     *
     * @return array{ok: bool, message_id: ?string, error: ?string, unregistered: bool}
     */
    public function send(array $target, array $message): array
    {
        $this->ensureConfigured();

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(15)
            ->post('https://fcm.googleapis.com/v1/projects/'.$this->projectId().'/messages:send', [
                'message' => $target + $message,
            ]);

        if ($response->successful()) {
            return ['ok' => true, 'message_id' => $response->json('name'), 'error' => null, 'unregistered' => false];
        }

        $status = (string) $response->json('error.status', '');
        $errorMessage = (string) $response->json('error.message', $response->body());
        $codes = collect($response->json('error.details', []))->pluck('errorCode')->filter()->all();

        $unregistered = isset($target['token']) && (
            in_array('UNREGISTERED', $codes, true)
            || $status === 'NOT_FOUND'
            || ($status === 'INVALID_ARGUMENT' && str_contains(strtolower($errorMessage), 'registration token'))
        );

        return [
            'ok' => false,
            'message_id' => null,
            'error' => trim(($codes[0] ?? $status).': '.$errorMessage, ': '),
            'unregistered' => $unregistered,
        ];
    }

    /**
     * Subscribe tokens to a topic. Returns an error code per token that failed (token => code),
     * empty when all succeeded. NOT_FOUND / INVALID_ARGUMENT mean the token itself is dead.
     *
     * @param  list<string>  $tokens
     * @return array<string, string>
     */
    public function subscribe(string $topic, array $tokens): array
    {
        return $this->manageTopic('batchAdd', $topic, $tokens);
    }

    /**
     * @param  list<string>  $tokens
     * @return array<string, string>
     */
    public function unsubscribe(string $topic, array $tokens): array
    {
        return $this->manageTopic('batchRemove', $topic, $tokens);
    }

    public static function isDeadTokenError(string $code): bool
    {
        return in_array(strtoupper($code), ['NOT_FOUND', 'INVALID_ARGUMENT'], true);
    }

    /** @return array<string, string> */
    private function manageTopic(string $action, string $topic, array $tokens): array
    {
        $this->ensureConfigured();
        $errors = [];

        foreach (array_chunk(array_values($tokens), self::IID_BATCH) as $chunk) {
            $response = Http::withToken($this->accessToken())
                ->withHeaders(['access_token_auth' => 'true'])
                ->acceptJson()
                ->timeout(15)
                ->post(self::IID_URL.':'.$action, [
                    'to' => '/topics/'.$topic,
                    'registration_tokens' => $chunk,
                ]);

            if (! $response->successful()) {
                // Whole call failed (auth, quota, network): report every token as failed, retry later.
                $code = (string) ($response->json('error') ?: 'HTTP_'.$response->status());
                foreach ($chunk as $token) {
                    $errors[$token] = is_string($code) ? $code : 'HTTP_'.$response->status();
                }
                Log::warning('FCM topic '.$action.' failed', ['topic' => $topic, 'status' => $response->status()]);

                continue;
            }

            foreach ((array) $response->json('results', []) as $i => $result) {
                if (! empty($result['error']) && isset($chunk[$i])) {
                    $errors[$chunk[$i]] = (string) $result['error'];
                }
            }
        }

        return $errors;
    }

    private function accessToken(): string
    {
        $c = $this->credentials();
        $cacheKey = 'fcm.access_token.'.md5($c['client_email']);

        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($c) {
            $now = time();
            $jwt = $this->jwt([
                'iss' => $c['client_email'],
                'scope' => self::SCOPES,
                'aud' => $c['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ], $c['private_key']);

            $response = Http::asForm()->timeout(15)->post($c['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            $token = $response->json('access_token');
            if (! $response->successful() || ! is_string($token)) {
                throw new RuntimeException('Could not get a Firebase access token (HTTP '.$response->status().').');
            }

            return $token;
        });
    }

    private function jwt(array $claims, string $privateKey): string
    {
        $encode = fn (array $part) => rtrim(strtr(base64_encode(json_encode($part, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
        $input = $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode($claims);

        $signature = '';
        if (! openssl_sign($input, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the Firebase token: check the private key in FIREBASE_CREDENTIALS.');
        }

        return $input.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
    }

    private function projectId(): ?string
    {
        return config('services.fcm.project_id') ?: ($this->credentials()['project_id'] ?? null);
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Push notifications are not configured: set FIREBASE_CREDENTIALS on the server.');
        }
    }

    private function credentials(): ?array
    {
        if ($this->credentialsLoaded) {
            return $this->credentials;
        }
        $this->credentialsLoaded = true;

        $value = trim((string) config('services.fcm.credentials', ''));
        if ($value === '') {
            return null;
        }

        if (! str_starts_with($value, '{')) {
            $path = str_starts_with($value, '/') ? $value : base_path($value);
            if (! is_readable($path)) {
                Log::warning('FIREBASE_CREDENTIALS file not readable', ['path' => $path]);

                return null;
            }
            $value = (string) file_get_contents($path);
        }

        $json = json_decode($value, true);
        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            Log::warning('FIREBASE_CREDENTIALS is not a service account key');

            return null;
        }

        return $this->credentials = $json;
    }
}
