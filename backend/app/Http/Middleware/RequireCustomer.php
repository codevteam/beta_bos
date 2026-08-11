<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards customer routes. The authenticated user is a customer (not platform
 * admin or store member). Used for storefront cart/checkout in future phases.
 */
class RequireCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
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
