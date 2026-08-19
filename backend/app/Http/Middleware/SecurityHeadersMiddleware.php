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
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $connectSrc = "'self'";
        if (app()->environment('local', 'testing')) {
            $connectSrc .= ' http://localhost:5173 http://localhost:5175 http://127.0.0.1:8000';
            $baseDomain = config('tenancy.base_domain', 'beta-bos.test');
            if ($baseDomain !== '') {
                $connectSrc .= ' http://panel.'.$baseDomain.':5173';
                $connectSrc .= ' http://'.$baseDomain.':5175';
                $connectSrc .= ' http://demo.'.$baseDomain.':5175';
            }
        }

        $csp = [
            'default-src' => "'self'",
            'script-src' => "'self' 'unsafe-inline' 'unsafe-eval'",
            'style-src' => "'self' 'unsafe-inline'",
            'img-src' => "'self' data: https:",
            'font-src' => "'self' data:",
            'connect-src' => $connectSrc,
            'frame-ancestors' => "'none'",
        ];

        $cspDirectives = collect($csp)->map(fn ($value) => $value)->implode('; ');

        $response->headers->set('Content-Security-Policy', $cspDirectives);

        return $response;
    }
}
