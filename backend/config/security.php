<?php

return [

    /*
    |--------------------------------------------------------------------------
    | CSP Connect Source Origins
    |--------------------------------------------------------------------------
    |
    | Comma-separated list of origins for the Content-Security-Policy
    | connect-src directive. Empty string means 'self' only.
    | In local/testing, development origins are appended automatically.
    |
    */

    'csp_connect_src' => env('CSP_CONNECT_SRC', ''),

    /*
    |--------------------------------------------------------------------------
    | HSTS includeSubDomains
    |--------------------------------------------------------------------------
    |
    | When true, the Strict-Transport-Security header includes includeSubDomains.
    | Only enable when ALL subdomains are guaranteed to serve HTTPS.
    |
    */

    'hsts_include_subdomains' => env('HSTS_INCLUDE_SUBDOMAINS', false),

    /*
    |--------------------------------------------------------------------------
    | Platform Admin Token Expiration
    |--------------------------------------------------------------------------
    |
    | Sanctum token expiration in minutes for platform-admin tokens.
    | null = never expire (not recommended for production).
    | Value is passed to Sanctum's createToken()->expiration() method.
    |
    */

    'platform_token_expiration' => env('SANCTUM_PLATFORM_TOKEN_EXPIRATION', 1440),

];
