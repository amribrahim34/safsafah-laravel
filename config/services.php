<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        // OAuth "Web application" client ID, used to verify Google sign-in ID tokens (aud claim).
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    'fcm' => [
        // Firebase service account key: a path to the JSON file (absolute, or relative to the
        // project root), or the JSON itself. Keep the file outside public/ and out of Git.
        'credentials' => env('FIREBASE_CREDENTIALS'),
        // Optional: defaults to project_id inside the service account key.
        'project_id' => env('FIREBASE_PROJECT_ID'),
        // Optional prefix for every topic name, e.g. "staging_" so a test server never
        // reaches real customers. Empty on production.
        'topic_prefix' => env('FCM_TOPIC_PREFIX', ''),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
