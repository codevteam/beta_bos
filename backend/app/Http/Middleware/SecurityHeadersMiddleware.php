<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    /**
     * CSP directives that must always be present regardless of env overrides.
     * These prevent structural weakening of the policy.
     */
    private const REQUIRED_DIRECTIVES = [
        'default-src',
        'frame-ancestors',
    ];

    /**
     * Patterns that must never appear in any CSP directive value.
     */
    private const FORBIDDEN_PATTERNS = [
        "'unsafe-eval'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');

        if ($request->isSecure()) {
            $hsts = 'max-age=31536000';
            if (config('security.hsts_include_subdomains', false)) {
                $hsts .= '; includeSubDomains';
            }
            $response->headers->set('Strict-Transport-Security', $hsts);
        }

        // ── CSP ───────────────────────────────────────────────────────────
        // The CSP is built structurally from env-driven origins.  A full
        // CSP_HEADER override is NOT supported because it could remove
        // default-src, frame-ancestors or introduce unsafe-eval.
        $csp = $this->buildCspDirectives();

        $response->headers->set('Content-Security-Policy', $csp);

        return $response;
    }

    /**
     * Build the CSP header string from individual directives.
     *
     * Origins for connect-src, style-src and font-src are read from
     * environment variables so the policy stays environment-driven
     * without allowing structural overrides.
     */
    private function buildCspDirectives(): string
    {
        $csp = [
            'default-src' => "'self'",
            'script-src' => "'self' 'unsafe-inline'",
            'style-src' => $this->buildStyleSrc(),
            'img-src' => "'self' data: https:",
            'font-src' => $this->buildFontSrc(),
            'connect-src' => $this->buildConnectSrc(),
            'frame-ancestors' => "'none'",
        ];

        $directives = collect($csp)
            ->map(fn ($value, $key) => $key.' '.$value)
            ->implode('; ');

        // Safety: reject forbidden patterns.
        foreach (self::FORBIDDEN_PATTERNS as $pattern) {
            if (str_contains($directives, $pattern)) {
                abort(500, "CSP contains forbidden pattern: {$pattern}");
            }
        }

        // Safety: ensure required directives are present.
        foreach (self::REQUIRED_DIRECTIVES as $directive) {
            if (! str_contains($directives, $directive.' ')) {
                abort(500, "CSP missing required directive: {$directive}");
            }
        }

        return $directives;
    }

    /**
     * Build style-src directive value.
     *
     * CSP_STYLE_SRC env: comma-separated origins to append.
     */
    private function buildStyleSrc(): string
    {
        $parts = ["'self'", "'unsafe-inline'"];

        $envOrigins = trim((string) env('CSP_STYLE_SRC', ''));
        if ($envOrigins !== '') {
            foreach (explode(',', $envOrigins) as $origin) {
                $origin = trim($origin);
                if ($origin !== '' && ! in_array($origin, $parts, true)) {
                    $parts[] = $origin;
                }
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Build font-src directive value.
     *
     * CSP_FONT_SRC env: comma-separated origins to append.
     */
    private function buildFontSrc(): string
    {
        $parts = ["'self'", 'data:'];

        $envOrigins = trim((string) env('CSP_FONT_SRC', ''));
        if ($envOrigins !== '') {
            foreach (explode(',', $envOrigins) as $origin) {
                $origin = trim($origin);
                if ($origin !== '' && ! in_array($origin, $parts, true)) {
                    $parts[] = $origin;
                }
            }
        }

        return implode(' ', $parts);
    }

    /**
     * Build connect-src directive value.
     *
     * CSP_CONNECT_SRC env: comma-separated origins to append.
     * In local/testing, development origins are appended automatically.
     */
    private function buildConnectSrc(): string
    {
        $parts = ["'self'"];

        // Environment-driven origins (read from config so tests can override).
        $envOrigins = trim((string) config('security.csp_connect_src', env('CSP_CONNECT_SRC', '')));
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
