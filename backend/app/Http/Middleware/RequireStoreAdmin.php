<?php

namespace App\Http\Middleware;

use App\Models\TenantMembership;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards store-admin routes. The authenticated user must hold an active
 * membership with a staff role (owner, manager, operator, editor) in the
 * resolved tenant. Customers (role `customer`) are explicitly denied so the
 * customer and store-admin surfaces never overlap.
 */
class RequireStoreAdmin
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

        /** @var TenantMembership|null $membership */
        $membership = TenantMembership::query()
            ->where('tenant_id', $this->context->id())
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->first();

        if ($membership === null || ! $membership->role->isStaff()) {
            abort(403);
        }

        $request->attributes->set('currentMembership', $membership);

        return $next($request);
    }
}
