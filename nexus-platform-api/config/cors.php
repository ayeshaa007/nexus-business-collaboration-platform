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
    | The SPA authenticates with Sanctum bearer tokens sent in the
    | Authorization header. Cross-site cookies are never used, so credentialed
    | CORS stays disabled while explicitly configured origins remain allowed.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map(
        static fn (string $origin): string => trim($origin),
        explode(',', (string) $allowedOrigins),
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],

    'exposed_headers' => [
        'Content-Disposition',
        'Retry-After',
        'X-Request-Id',
    ],

    'max_age' => 0,

    'supports_credentials' => false,

];
