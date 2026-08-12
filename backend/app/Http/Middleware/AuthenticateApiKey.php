<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates requests using an API key (for storefront app).
 *
 * The API key must be provided in the Authorization header as "Bearer <key>".
 * The key is verified against the tenant resolved from the request host.
 */
class AuthenticateApiKey
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next, ...$scopes): Response
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        $authHeader = $request->header('Authorization');

        if (! $authHeader || ! str_starts_with($authHeader, 'Bearer ')) {
            abort(401);
        }

        $plainKey = substr($authHeader, 7);
        $keyPrefix = substr($plainKey, 0, 12);
        $tenantId = $this->context->id();

        $apiKey = ApiKey::query()
            ->where('tenant_id', $tenantId)
            ->where('key_prefix', $keyPrefix)
            ->where('is_active', true)
            ->first();

        if ($apiKey === null || ! $apiKey->verifyKey($plainKey) || ! $apiKey->isValid()) {
            abort(401);
        }

        if ($scopes !== []) {
            $hasScope = collect($scopes)->some(fn (string $scope) => in_array($scope, $apiKey->scopes ?? []));
            if (! $hasScope) {
                abort(403);
            }
        }

        $apiKey->recordUsage();

        $request->attributes->set('api_key', $apiKey);
        $request->attributes->set('api_key_scopes', $apiKey->scopes ?? []);

        return $next($request);
    }
}
