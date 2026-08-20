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
     *
     * These are checked against the final CSP string via str_contains().
     * Note: 'data:' and 'blob:' are NOT listed here because they appear
     * in legitimate hardcoded directives (img-src, font-src).  They are
     * rejected at the per-origin level in validateOrigin() instead.
     */
    private const FORBIDDEN_ORIGIN_PATTERNS = [
        '*',
        'javascript:',
    ];

    /**
     * CSP keyword values that are allowed in directive sources.
     * These are NOT origins — they are CSP keywords handled separately
     * from validateOrigin().
     */
    private const CSP_KEYWORDS = ["'self'", "'unsafe-inline'"];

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

        // Safety: reject forbidden origin patterns (wildcards, javascript:).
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
     * Only valid http(s) origins are accepted.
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
     * The security policy is:
     *   - ONLY http:// or https:// origins with optional port are allowed
     *   - CSP keywords 'self' and 'unsafe-inline' are handled separately
     *   - ALL other values are rejected: data:, blob:, javascript:,
     *     unsafe-eval, wildcards (*), paths, query strings, fragments,
     *     credentials, whitespace, malformed ports
     *
     * This method is called for env-driven origins.  Hardcoded CSP values
     * (like img-src data:) are not subject to this validation.
     */
    private function validateOrigin(string $origin): void
    {
        $origin = trim($origin);
        if ($origin === '') {
            return;
        }

        // CSP keywords handled separately from origin validation.
        if (in_array($origin, self::CSP_KEYWORDS, true)) {
            return;
        }

        // MUST be a valid http(s) origin: scheme://host or scheme://host:port
        // - No paths (/), query strings (?), fragments (#)
        // - No credentials (user:pass@)
        // - No whitespace
        // - Port must be 1-65535 (1-5 digits)
        // - Host must be a valid hostname (alphanumeric, dots, hyphens)
        if (preg_match('#^https?://[a-zA-Z0-9]([a-zA-Z0-9._-]*[a-zA-Z0-9])?(:([1-9][0-9]{0,4}))?$#', $origin)) {
            $port = $this->extractPort($origin);
            if ($port === null || ($port >= 1 && $port <= 65535)) {
                return;
            }
        }

        // Reject everything else: data:, blob:, javascript:,
        // unsafe-eval, wildcards, paths, malformed origins, etc.
        abort(500, "CSP origin rejected: {$origin}");
    }

    /**
     * Extract the port number from an origin, or null if none.
     */
    private function extractPort(string $origin): ?int
    {
        if (preg_match('#^https?://[^:]+:(\d+)$#', $origin, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }
}
