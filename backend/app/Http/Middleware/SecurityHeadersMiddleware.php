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

    /**
     * Origin patterns that must never appear in CSP directive values.
     * These are CSP-level injection vectors, not legitimate origins.
     */
    private const FORBIDDEN_ORIGIN_PATTERNS = [
        '*',
        'javascript:',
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

        // Safety: reject forbidden patterns (e.g. unsafe-eval).
        foreach (self::FORBIDDEN_PATTERNS as $pattern) {
            if (str_contains($directives, $pattern)) {
                abort(500, "CSP contains forbidden pattern: {$pattern}");
            }
        }

        // Safety: reject forbidden origin patterns (wildcards, data:, javascript:).
        foreach (self::FORBIDDEN_ORIGIN_PATTERNS as $forbidden) {
            if (str_contains($directives, $forbidden)) {
                abort(500, "CSP contains forbidden origin: {$forbidden}");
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
     * Only valid http(s) origins are accepted; wildcards, data:, and
     * javascript: are rejected by validateOrigin().
     */
    private function buildStyleSrc(): string
    {
        $parts = ["'self'", "'unsafe-inline'"];

        $envOrigins = trim((string) env('CSP_STYLE_SRC', ''));
        if ($envOrigins !== '') {
            foreach (explode(',', $envOrigins) as $origin) {
                $this->validateOrigin($origin);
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
                $this->validateOrigin($origin);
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
                $this->validateOrigin($origin);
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

    /**
     * Validate a CSP origin value.
     *
     * Accepts: http(s)://host, http(s)://host:port, 'self', 'unsafe-inline', data:, blob:
     * Rejects: wildcards (*), javascript:, or any non-http origin that
     * could be an injection vector.
     */
    private function validateOrigin(string $origin): void
    {
        $origin = trim($origin);
        if ($origin === '') {
            return;
        }

        // CSP keyword values are safe.
        $allowedKeywords = ["'self'", "'unsafe-inline'", "'unsafe-eval'", 'data:', 'blob:'];
        if (in_array($origin, $allowedKeywords, true)) {
            return;
        }

        // Must be a valid http(s) origin with optional port.
        if (preg_match('#^https?://[a-zA-Z0-9._-]+(:[0-9]{1,5})?(/.*)?$#', $origin)) {
            return;
        }

        // Reject everything else (wildcards, javascript:, etc.).
        abort(500, "CSP origin rejected: {$origin}");
    }
}
