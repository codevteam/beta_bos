<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CorsMiddleware
{
    /**
     * Primary CORS middleware (registered in global stack BEFORE HandleCors).
     *
     * For OPTIONS preflight: intercepts and returns 204 with correct headers
     * or no headers (fail-closed).  HandleCors never runs for OPTIONS.
     *
     * For actual requests: calls $next() which lets HandleCors add headers,
     * then strips any CORS headers for origins not in the allowed list.
     * This provides defense-in-depth against HandleCors misconfiguration
     * (e.g. Fruitcake's isSingleOriginAllowed bypass).
     *
     * Both CorsMiddleware and HandleCors read from config('cors.allowed_origins').
     */
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');

        // No Origin header → not a CORS request.
        if ($origin === null) {
            return $next($request);
        }

        $allowedOrigins = (array) config('cors.allowed_origins', []);

        // ── Preflight OPTIONS ────────────────────────────────────────
        // Intercept before HandleCors.  Return 204 with or without headers.
        if ($request->isMethod('OPTIONS')) {
            $response = response('', 204);
            $response->headers->set('Vary', 'Origin, Access-Control-Request-Method');

            if (in_array($origin, $allowedOrigins, true)) {
                $this->setCorsHeaders($response, $origin);
                $response->headers->set('Access-Control-Max-Age', '86400');
            }
            // Fail closed: no CORS headers for unrecognized origins.

            return $response;
        }

        // ── Actual request ───────────────────────────────────────────
        // Let HandleCors add its headers first (via $next pipeline).
        // Then strip any CORS headers for disallowed origins.
        $response = $next($request);

        if (! in_array($origin, $allowedOrigins, true)) {
            // Defense-in-depth: strip CORS headers HandleCors may have added
            // for this disallowed origin (e.g. Fruitcake single-origin bypass).
            $response->headers->remove('Access-Control-Allow-Origin');
            $response->headers->remove('Access-Control-Allow-Credentials');
            $response->headers->remove('Access-Control-Allow-Methods');
            $response->headers->remove('Access-Control-Expose-Headers');
        }

        return $response;
    }

    /**
     * Set the standard CORS response headers.
     */
    private function setCorsHeaders(Response $response, string $origin): void
    {
        $response->headers->set('Access-Control-Allow-Origin', $origin);
        $response->headers->set('Access-Control-Allow-Credentials', 'true');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Store-Api-Key, X-Tenant-Host, X-Request-Id, X-XSRF-TOKEN');
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
    }
}
