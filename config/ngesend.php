<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | ngesend API Key
    |--------------------------------------------------------------------------
    |
    | Your server-side ngesend API key (ngs_live_... or ngs_test_...) generated
    | in https://ngesend.dev/console/api-keys.
    |
    */
    'api_key' => env('NGESEND_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | ngesend API Base URL
    |--------------------------------------------------------------------------
    |
    | Override only if pointing to a custom proxy or local mock server.
    |
    */
    'base_url' => env('NGESEND_BASE_URL', 'https://api.ngesend.dev'),

    /*
    |--------------------------------------------------------------------------
    | HTTP Timeout (Seconds)
    |--------------------------------------------------------------------------
    */
    'timeout' => (float) env('NGESEND_TIMEOUT', 30.0),

    /*
    |--------------------------------------------------------------------------
    | Webhook Signing Secret
    |--------------------------------------------------------------------------
    |
    | Signing secret (whsec_...) used to verify incoming ngesend webhooks via
    | Ngesend\Webhooks::constructEvent().
    |
    */
    'webhook_secret' => env('NGESEND_WEBHOOK_SECRET'),
];
