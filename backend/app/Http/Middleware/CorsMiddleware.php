<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CorsMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $origin = $request->headers->get('Origin');

        $allowedOrigins = [
            'http://localhost:5173',
            'http://localhost:5175',
            'http://panel.beta-bos.test:5173',
            'http://beta-bos.test:5175',
            'http://demo.beta-bos.test:5175',
            'http://127.0.0.1:5173',
            'http://127.0.0.1:5175',
        ];

        if (in_array($origin, $allowedOrigins, true)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Allow-Credentials', 'true');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Store-Api-Key, X-Tenant-Host, X-Request-Id, X-XSRF-TOKEN');
            $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
            $response->headers->set('Access-Control-Max-Age', '86400');
        }

        if ($request->isMethod('OPTIONS')) {
            $response->setStatusCode(204);
            $response->headers->remove('Content-Type');
        }

        return $response;
    }
}
