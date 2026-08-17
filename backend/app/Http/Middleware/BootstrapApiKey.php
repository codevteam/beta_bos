<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BootstrapApiKey
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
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

        $this->context->set($apiKey->tenant);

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
