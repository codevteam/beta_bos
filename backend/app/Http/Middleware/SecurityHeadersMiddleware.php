<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');

        if ($request->isSecure()) {
            // Only includeSubDomains when explicitly enabled; not all subdomains
            // may serve HTTPS behind the same termination point.
            $hsts = 'max-age=31536000';
            if (config('security.hsts_include_subdomains', false)) {
                $hsts .= '; includeSubDomains';
            }
            $response->headers->set('Strict-Transport-Security', $hsts);
        }

        // ── CSP ───────────────────────────────────────────────────────────
        // unsafe-eval is NOT required: Vue 3 production builds pre-compile
        // templates via Vite; no eval() or new Function() exists in any app.
        //
        // CSP_HEADER env overrides the entire CSP string so that the API and
        // SPA responses share an identical policy.  When unset, the directive
        // map is built from individual config values.
        $envCsp = trim((string) env('CSP_HEADER', ''));

        if ($envCsp !== '') {
            $cspDirectives = $envCsp;
        } else {
            $connectSrc = $this->buildConnectSrc();

            $csp = [
                'default-src' => "'self'",
                'script-src' => "'self' 'unsafe-inline'",
                'style-src' => "'self' 'unsafe-inline'",
                'img-src' => "'self' data: https:",
                'font-src' => "'self' data:",
                'connect-src' => $connectSrc,
                'frame-ancestors' => "'none'",
            ];

            $cspDirectives = collect($csp)->map(fn ($value, $key) => $key.' '.$value)->implode('; ');
        }

        $response->headers->set('Content-Security-Policy', $cspDirectives);

        return $response;
    }

    /**
     * Build the CSP connect-src directive value.
     *
     * In production, origins come from the CSP_CONNECT_SRC env var.
     * In local/testing, development origins are appended automatically.
     */
    private function buildConnectSrc(): string
    {
        $parts = ["'self'"];

        // Environment-driven production origins.
        $envOrigins = trim((string) config('security.csp_connect_src', ''));
        if ($envOrigins !== '') {
            foreach (explode(',', $envOrigins) as $origin) {
                $origin = trim($origin);
                if ($origin !== '' && ! in_array($origin, $parts, true)) {
                    $parts[] = $origin;
                }
            }
        }

        // Local/testing development origins — never included in production.
        if (app()->environment('local', 'testing')) {
            $devOrigins = [
                'http://localhost:5173',
                'http://localhost:5175',
                'http://127.0.0.1:8000',
            ];
            $baseDomain = config('tenancy.base_domain', 'beta-bos.test');
            if ($baseDomain !== '') {
                $devOrigins[] = 'http://panel.'.$baseDomain.':5173';
                $devOrigins[] = 'http://'.$baseDomain.':5175';
                $devOrigins[] = 'http://demo.'.$baseDomain.':5175';
            }
            foreach ($devOrigins as $origin) {
                if (! in_array($origin, $parts, true)) {
                    $parts[] = $origin;
                }
            }
        }

        return implode(' ', $parts);
    }
}
