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
        $host = $this->hostNormalizer->normalize($request->getHost());

        if ($host === null && app()->environment('local')) {
            $host = 'demo.beta-bos.test';
        }

        if ($host === null) {
            abort(404);
        }

        if ($host === config('tenancy.platform_admin_host')) {
            $this->context->clear();

            return $next($request);
        }

        $tenant = $this->tenants->findActiveByHost($host);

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
