<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    // Hardcoded fallback origins for local/testing. In production, the
    // CorsMiddleware reads CORS_ALLOWED_ORIGINS env instead.
    'allowed_origins' => [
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
    ],
    // When set, overrides allowed_origins above. Comma-separated in env.
    'allowed_origins_env' => env('CORS_ALLOWED_ORIGINS', ''),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => true,
];
