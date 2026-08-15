<?php

namespace App\Http\Middleware;

use App\Contracts\TenantRepository;
use App\Models\TenantMembership;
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
        if ($this->context->hasTenant()) {
            return $next($request);
        }

        $host = $this->hostNormalizer->normalize($request->getHost());

        if ($host === null && app()->environment('local')) {
            $host = 'demo.beta-bos.test';
        }

        $tenantHostHeader = $request->headers->get('X-Tenant-Host');
        if ($tenantHostHeader !== null) {
            $normalizedHeader = $this->hostNormalizer->normalize($tenantHostHeader);

            if ($normalizedHeader !== null) {
                $host = $normalizedHeader;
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

        if ($tenant === null) {
            $user = $request->user();

            if ($user !== null) {
                $membership = TenantMembership::query()
                    ->withoutGlobalScopes()
                    ->where('user_id', $user->getKey())
                    ->where('status', 'active')
                    ->first();

                if ($membership !== null) {
                    $tenant = $this->tenants->findActive($membership->tenant_id);
                }
            }
        }

        if ($tenant === null) {
            abort(404);
        }

        $this->context->set($tenant);

        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
