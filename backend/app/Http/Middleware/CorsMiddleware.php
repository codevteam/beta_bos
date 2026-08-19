<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CorsMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $origin = $request->headers->get('Origin');

        if ($origin === null) {
            return $response;
        }

        $allowedOrigins = $this->allowedOrigins();

        if (! in_array($origin, $allowedOrigins, true)) {
            // Fail closed: no CORS headers for unrecognized origins.
            if ($request->isMethod('OPTIONS')) {
                $response->setStatusCode(403);
                $response->headers->remove('Content-Type');
            }

            return $response;
        }

        $response->headers->set('Access-Control-Allow-Origin', $origin);
        $response->headers->set('Access-Control-Allow-Credentials', 'true');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Store-Api-Key, X-Tenant-Host, X-Request-Id, X-XSRF-TOKEN');
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
        $response->headers->set('Access-Control-Max-Age', '86400');

        if ($request->isMethod('OPTIONS')) {
            $response->setStatusCode(204);
            $response->headers->remove('Content-Type');
        }

        return $response;
    }

    /**
     * Resolve allowed CORS origins from environment or config.
     *
     * In production, CORS_ALLOWED_ORIGINS must be set explicitly.
     * In local/testing, development origins are used as defaults.
     * Empty string = fail closed (no CORS headers).
     */
    private function allowedOrigins(): array
    {
        $env = trim((string) config('cors.allowed_origins_env', ''));

        if ($env !== '') {
            return array_map('trim', explode(',', $env));
        }

        // Fallback: use config/cors.php for local/testing only.
        if (app()->environment('local', 'testing')) {
            return config('cors.allowed_origins', []);
        }

        // Production without CORS_ALLOWED_ORIGINS set = fail closed.
        return [];
    }
}
