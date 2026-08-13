<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class LogHttpRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);
        $requestId = $request->headers->get('X-Request-Id');

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            Log::channel('api')->error('Unhandled exception', [
                'request_id' => $requestId,
                'method' => $request->method(),
                'path' => $request->path(),
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        $duration = round((microtime(true) - $start) * 1000, 2);

        if ($duration > 1000 || $response->getStatusCode() >= 500) {
            Log::channel('api')->warning('Slow or failing request', [
                'request_id' => $requestId,
                'method' => $request->method(),
                'path' => $request->path(),
                'status' => $response->getStatusCode(),
                'duration_ms' => $duration,
            ]);
        }

        return $response;
    }
}
