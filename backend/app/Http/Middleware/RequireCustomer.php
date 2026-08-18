<?php

namespace App\Http\Middleware;

use App\Models\TenantMembership;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards customer routes (storefront cart and future customer flows).
 *
 * The authenticated user must belong to the tenant resolved from the request
 * host: platform admins are denied, and users without an active membership in
 * the resolved tenant are denied. Tenant identity never comes from the client;
 * it is resolved from the Host by {@see ResolveTenantFromHost}.
 */
class RequireCustomer
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        if ($user->is_platform_admin) {
            abort(403);
        }

        $isMember = TenantMembership::query()
            ->where('tenant_id', $this->context->id())
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $isMember) {
            abort(403);
        }

        return $next($request);
    }
}
