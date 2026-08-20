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
     * For OPTIONS preflight: intercepts ALL OPTIONS before HandleCors and
     * returns 204 with correct headers for allowed origins, or bare 204 for
     * disallowed origins / missing Origin.  HandleCors never runs for OPTIONS.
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
        // ── Preflight OPTIONS ────────────────────────────────────────
        // Intercept ALL OPTIONS before HandleCors.  HandleCors's
        // isPreflightRequest() only checks OPTIONS + Access-Control-Request-
        // Method, not Origin — so it would add CORS headers even without
        // an Origin.  We return a bare 204 in that case.
        if ($request->isMethod('OPTIONS')) {
            $origin = $request->headers->get('Origin');
            $allowedOrigins = (array) config('cors.allowed_origins', []);

            $response = response('', 204);
            $response->headers->set('Vary', 'Origin, Access-Control-Request-Method');

            if ($origin !== null && in_array($origin, $allowedOrigins, true)) {
                $this->setCorsHeaders($response, $origin);
                $response->headers->set('Access-Control-Max-Age', '86400');
            }
            // Fail closed: no CORS headers for unrecognized or missing origins.

            return $response;
        }

        // ── Actual request ───────────────────────────────────────────
        $origin = $request->headers->get('Origin');

        if ($origin === null) {
            return $next($request);
        }

        // Let HandleCors add its headers first (via $next pipeline).
        $response = $next($request);

        $allowedOrigins = (array) config('cors.allowed_origins', []);

        if (! in_array($origin, $allowedOrigins, true)) {
            // Defense-in-depth: strip ALL CORS headers HandleCors may have
            // added for this disallowed origin (e.g. Fruitcake single-origin
            // bypass).
            foreach (['Access-Control-Allow-Origin', 'Access-Control-Allow-Credentials', 'Access-Control-Allow-Methods', 'Access-Control-Allow-Headers', 'Access-Control-Expose-Headers', 'Access-Control-Max-Age'] as $header) {
                $response->headers->remove($header);
            }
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
