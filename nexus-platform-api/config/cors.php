<?php

$allowedOrigins = env(
    'CORS_ALLOWED_ORIGINS',
    env('FRONTEND_URL', 'http://localhost:5173'),
);

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | The SPA authenticates with Sanctum's stateful cookie flow, so the API
    | must allow credentials from explicitly configured frontend origins.
    | Wildcards are intentionally not used when credentials are enabled.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map(
        static fn (string $origin): string => trim($origin),
        explode(',', (string) $allowedOrigins),
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [
        'Content-Disposition',
        'Retry-After',
        'X-Request-Id',
    ],

    'max_age' => 0,

    'supports_credentials' => true,

];
