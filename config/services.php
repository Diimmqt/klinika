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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | SATUSEHAT Kemenkes (Endpoint Global Multi-Klinik)
    |--------------------------------------------------------------------------
    | Organization ID, Client ID, dan Client Secret disimpan terenkripsi per
    | klinik pada tabel `clinics`, bukan satu pasang secara global.
    */
    'satusehat' => [
        'timeout' => (int) env('SATUSEHAT_TIMEOUT', 15),
        'token_cache_buffer_seconds' => (int) env('SATUSEHAT_TOKEN_BUFFER_SECONDS', 120),
        'environments' => [
            'sandbox' => [
                'auth_url' => env('SATUSEHAT_SANDBOX_AUTH_URL', 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1'),
                'fhir_url' => env('SATUSEHAT_SANDBOX_FHIR_URL', 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1'),
                'kfa_url' => env('SATUSEHAT_SANDBOX_KFA_URL', 'https://api-satusehat-stg.dto.kemkes.go.id/kfa-v2'),
            ],
            'production' => [
                'auth_url' => env('SATUSEHAT_PROD_AUTH_URL', 'https://api-satusehat.kemkes.go.id/oauth2/v1'),
                'fhir_url' => env('SATUSEHAT_PROD_FHIR_URL', 'https://api-satusehat.kemkes.go.id/fhir-r4/v1'),
                'kfa_url' => env('SATUSEHAT_PROD_KFA_URL', 'https://api-satusehat.kemkes.go.id/kfa-v2'),
            ],
        ],
    ],

];
