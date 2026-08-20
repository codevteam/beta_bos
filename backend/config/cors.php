<?php

$env = trim((string) env('CORS_ALLOWED_ORIGINS', ''));
$isProduction = ((string) env('APP_ENV', 'local')) === 'production';

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],

    /*
    |--------------------------------------------------------------------------
    | Allowed Origins
    |--------------------------------------------------------------------------
    |
    | Both the built-in HandleCors (Fruitcake) and the custom CorsMiddleware
    | read this value.  In production the list comes exclusively from the
    | CORS_ALLOWED_ORIGINS env var.  An empty env in production = fail closed.
    |
    | In local/testing, development origins are used as safe defaults when
    | CORS_ALLOWED_ORIGINS is not explicitly set.
    |
    */

    'allowed_origins' => $env !== ''
        ? array_filter(array_map('trim', explode(',', $env)))
        : ($isProduction ? [] : [
            'http://localhost:5173',
            'http://localhost:5174',
            'http://localhost:5175',
            'http://localhost:5176',
            'http://panel.beta-bos.test:5173',
            'http://beta-bos.test:5174',
            'http://store-1.beta-bos.test:5175',
            'http://admin.beta-bos.test:5176',
            'http://demo.beta-bos.test:5175',
            'http://127.0.0.1:5173',
            'http://127.0.0.1:5174',
            'http://127.0.0.1:5175',
            'http://127.0.0.1:5176',
        ]),

    'allowed_origins_env' => $env,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => true,
];
