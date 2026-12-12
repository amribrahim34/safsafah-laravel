<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

/** A throwaway service account key so FcmClient can sign its token request. */
function fakeFirebaseCredentials(): void
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);

    config()->set('services.fcm.credentials', json_encode([
        'type' => 'service_account',
        'project_id' => 'safsafah-test',
        'client_email' => 'push@safsafah-test.iam.gserviceaccount.com',
        'private_key' => $pem,
        'token_uri' => 'https://oauth2.googleapis.com/token',
    ]));
    app()->forgetInstance(\App\Services\Push\FcmClient::class);

    // After-response jobs run inline in tests.
    Bus::withoutDispatchingAfterResponses();
}

/**
 * Fake FCM: every topic call succeeds unless its token is in $deadTokens; sends succeed unless
 * the token is in $unregisteredTokens.
 */
function fakeFcm(array $deadTokens = [], array $unregisteredTokens = []): void
{
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'test-access', 'expires_in' => 3600]),
        'iid.googleapis.com/*' => function ($request) use ($deadTokens) {
            return Http::response(['results' => array_map(
                fn ($t) => in_array($t, $deadTokens, true) ? ['error' => 'NOT_FOUND'] : (object) [],
                $request['registration_tokens'],
            )]);
        },
        'fcm.googleapis.com/*' => function ($request) use ($unregisteredTokens) {
            $token = $request['message']['token'] ?? null;
            if ($token && in_array($token, $unregisteredTokens, true)) {
                return Http::response(['error' => [
                    'code' => 404, 'status' => 'NOT_FOUND', 'message' => 'Requested entity was not found.',
                    'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']],
                ]], 404);
            }

            return Http::response(['name' => 'projects/safsafah-test/messages/123']);
        },
    ]);
}

/** Topics FCM was asked to add $token to (minus later removals), from recorded requests. */
function fcmTopicCalls(string $action): array
{
    return Http::recorded()
        ->filter(fn ($pair) => str_contains($pair[0]->url(), 'iid.googleapis.com') && str_ends_with($pair[0]->url(), ':'.$action))
        ->map(fn ($pair) => substr($pair[0]['to'], strlen('/topics/')))
        ->values()
        ->all();
}
