<?php

namespace App\Http\Middleware;

use App\Enums\MembershipRole;
use App\Models\TenantMembership;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures the authenticated user holds an active membership in the tenant that
 * was resolved from the request host.
 *
 * Tenant identity is never trusted from the body, query string or route
 * parameters; it only comes from {@see ResolveTenantFromHost}. The matched
 * membership is loaded onto the request as `currentMembership` so controllers
 * and policies can authorize by role without re-querying.
 *
 * Usage with role scoping: `tenant.role:owner` or `tenant.role:owner,manager`.
 * The roles are matched against {@see MembershipRole} values (snake_case) or
 * names (e.g. "owner"). With no parameter, any active membership is accepted.
 */
class RequireTenantMembership
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next, mixed ...$roles): Response
    {
        $roleString = implode(',', $roles);

        if (! $this->context->hasTenant()) {
            abort(404);
        }

        $user = $request->user();
        $tenantId = $this->context->id();

        if ($user === null) {
            abort(401);
        }

        // Platform admins operate only on the platform host, where no tenant is
        // resolved. If they ever reach a tenant route, deny explicitly.
        if ($user->is_platform_admin) {
            abort(403);
        }

        $query = TenantMembership::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->getKey())
            ->where('status', 'active');

        $allowedRoles = $this->resolveRoles($roleString);
        if ($allowedRoles !== []) {
            $query->whereIn('role', $allowedRoles);
        }

        /** @var TenantMembership|null $membership */
        $membership = $query->first();

        if ($membership === null) {
            abort(403);
        }

        $request->attributes->set('currentMembership', $membership);

        return $next($request);
    }

    /**
     * Maps short role tokens (e.g. "owner", "manager") or full enum values
     * (e.g. "tenant_owner") to {@see MembershipRole} values.
     *
     * @return list<string>
     */
    private function resolveRoles(?string $roles): array
    {
        if ($roles === null || trim($roles) === '') {
            return [];
        }

        $resolved = [];
        foreach (explode(',', $roles) as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }

            foreach (MembershipRole::cases() as $case) {
                // "tenant_owner" matches the value directly; "owner" matches the
                // part after the common enum prefix ("tenant_", "store_").
                $short = preg_replace('/^(tenant_|store_|order_|content_)/', '', $case->value);
                if ($case->value === $token || $short === $token) {
                    $resolved[$case->value] = $case->value;
                    break;
                }
            }
        }

        return array_values($resolved);
    }
}
