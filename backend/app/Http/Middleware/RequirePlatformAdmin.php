<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards platform-only routes (e.g. admin.<base-domain>).
 *
 * Platform Admins operate outside any tenant context: the request must not be
 * bound to a store, and the authenticated user must carry the platform-admin
 * flag. Support access to tenant data is a separate, explicit, audited path and
 * is intentionally not granted here.
 */
class RequirePlatformAdmin
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->context->hasTenant()) {
            abort(404);
        }

        $user = $request->user();

        if ($user === null || ! $user->is_platform_admin) {
            abort(403);
        }

        return $next($request);
    }
}
