<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class GenerateRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = $request->headers->get('X-Request-Id');

        // Request IDs enter from an untrusted client header and are written to
        // logs. Keep only bounded printable identifiers to prevent log
        // injection and accidental propagation of arbitrary secret material.
        if (! is_string($incoming) || ! preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._:-]{0,99}\z/', $incoming)) {
            $request->headers->set('X-Request-Id', (string) Str::uuid());
        }

        $response = $next($request);

        if (! $response->headers->has('X-Request-Id')) {
            $response->headers->set('X-Request-Id', $request->headers->get('X-Request-Id'));
        }

        return $response;
    }
}
