<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates requests using a store API key.
 *
 * The API key must be provided in the X-Store-Api-Key header.
 * If tenant is not already resolved, the key is used to resolve it.
 */
class AuthenticateApiKey
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next, ...$scopes): Response
    {
        $apiKeyHeader = $request->header('X-Store-Api-Key');

        if ($apiKeyHeader === null) {
            abort(401);
        }

        $keyPrefix = substr($apiKeyHeader, 0, 16);

        $apiKey = ApiKey::query()
            ->where('key_prefix', $keyPrefix)
            ->where('is_active', true)
            ->first();

        if ($apiKey === null || ! $apiKey->verifyKey($apiKeyHeader) || ! $apiKey->isValid()) {
            abort(401);
        }

        if (! $this->context->hasTenant()) {
            $this->context->set($apiKey->tenant);
        } elseif ($this->context->id() !== $apiKey->tenant_id) {
            abort(403);
        }

        $apiKey->recordUsage();

        $request->attributes->set('api_key', $apiKey);
        $request->attributes->set('api_key_scopes', $apiKey->scopes ?? []);

        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
