<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireGatewayHostMatch
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->context->hasTenant()) {
            return $next($request);
        }

        $host = strtolower(trim($request->getHost(), '.'));

        if ($host === '') {
            abort(404);
        }

        $tenant = $this->context->tenant();

        $hasMatchingDomain = $tenant->domains()
            ->where('status', 'active')
            ->where('host', $host)
            ->exists();

        if (! $hasMatchingDomain) {
            abort(404);
        }

        return $next($request);
    }
}
