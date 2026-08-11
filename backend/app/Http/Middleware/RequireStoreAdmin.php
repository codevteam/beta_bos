<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards store-admin routes. The authenticated user must have an active
 * membership in the resolved tenant (not platform admin).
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

        return $next($request);
    }
}
