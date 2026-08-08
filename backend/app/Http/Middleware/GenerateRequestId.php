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
        if (! $request->headers->has('X-Request-Id')) {
            $request->headers->set('X-Request-Id', (string) Str::uuid());
        }

        $response = $next($request);

        if (! $response->headers->has('X-Request-Id')) {
            $response->headers->set('X-Request-Id', $request->headers->get('X-Request-Id'));
        }

        return $response;
    }
}
