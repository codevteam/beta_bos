<?php

namespace App\Http\Middleware;

use App\Contracts\TenantRepository;
use App\Tenancy\HostNormalizer;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantFromHost
{
    public function __construct(
        private readonly HostNormalizer $hostNormalizer,
        private readonly TenantRepository $tenants,
        private readonly TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // If tenant context is already set (e.g., by authenticate.gateway), don't override or clear it.
        $contextAlreadySet = $this->context->hasTenant();
        if ($contextAlreadySet) {
            return $next($request);
        }

        $host = $this->hostNormalizer->normalize($request->getHost());

        if ($host === null && app()->environment('local')) {
            $host = 'demo.beta-bos.test';
        }

        // X-Tenant-Host allows the frontend to override the resolved host for
        // local development where DNS wildcards may not be available. This
        // header MUST be stripped by the reverse proxy in production to prevent
        // tenant resolution hijacking.
        if (app()->environment('local', 'testing')) {
            $tenantHostHeader = $request->headers->get('X-Tenant-Host');
            if ($tenantHostHeader !== null) {
                $normalizedHeader = $this->hostNormalizer->normalize($tenantHostHeader);

                if ($normalizedHeader !== null) {
                    $host = $normalizedHeader;
                }
            }
        }

        if ($host === null) {
            abort(404);
        }

        if ($host === config('tenancy.platform_admin_host')) {
            $this->context->clear();

            return $next($request);
        }

        if ($host === config('tenancy.store_admin_host')) {
            $this->context->clear();

            return $next($request);
        }

        $tenant = $this->tenants->findActiveByHost($host);

        if ($tenant === null && app()->environment('local')) {
            $tenant = $this->tenants->findActiveByHost('demo.beta-bos.test');
        }

        if ($tenant === null) {
            abort(404);
        }

        $this->context->set($tenant);

        try {
            return $next($request);
        } finally {
            // Only clear if this middleware set the context (i.e., context was not already set)
            if (! $contextAlreadySet) {
                $this->context->clear();
            }
        }
    }
}
