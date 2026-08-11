<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiKeyController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('currentMembership')->tenant;

        $keys = $tenant->apiKeys()
            ->latest()
            ->get()
            ->map(fn (ApiKey $key) => [
                'id' => $key->id,
                'name' => $key->name,
                'key_prefix' => $key->key_prefix,
                'scopes' => $key->scopes,
                'is_active' => $key->is_active,
                'last_used_at' => $key->last_used_at?->toIso8601String(),
                'expires_at' => $key->expires_at?->toIso8601String(),
                'created_at' => $key->created_at->toIso8601String(),
            ]);

        return response()->json(['api_keys' => $keys]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get('currentMembership')->tenant;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['nullable', 'array'],
            'scopes.*' => ['string', 'in:public_read,catalog_read,catalog_write,orders_read,orders_write,media_read,media_write'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $plainKey = ApiKey::generateKey();
        $keyHash = ApiKey::hashKey($plainKey);
        $keyPrefix = substr($plainKey, 0, 12); // e.g., "sk_live_a1b2c3d4"

        $apiKey = ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => $data['name'],
            'key_hash' => $keyHash,
            'key_prefix' => $keyPrefix,
            'scopes' => $data['scopes'] ?? ['public_read', 'catalog_read'],
            'expires_at' => $data['expires_at'] ?? null,
            'is_active' => true,
            'created_by' => $request->user()->getKey(),
        ]);

        $this->audit->log(
            'api_key.created',
            ApiKey::class,
            $apiKey->id,
            null,
            ['name' => $apiKey->name, 'scopes' => $apiKey->scopes],
            $request,
        );

        // Return the plain key only once on creation
        return response()->json([
            'api_key' => [
                'id' => $apiKey->id,
                'name' => $apiKey->name,
                'key' => $plainKey, // Only returned once!
                'key_prefix' => $apiKey->key_prefix,
                'scopes' => $apiKey->scopes,
                'is_active' => $apiKey->is_active,
                'expires_at' => $apiKey->expires_at?->toIso8601String(),
                'created_at' => $apiKey->created_at->toIso8601String(),
            ],
        ], 201);
    }

    public function destroy(Request $request, ApiKey $apiKey): JsonResponse
    {
        $tenant = $request->attributes->get('currentMembership')->tenant;

        if ($apiKey->tenant_id !== $tenant->id) {
            abort(404);
        }

        $before = ['name' => $apiKey->name, 'scopes' => $apiKey->scopes];

        $apiKey->delete();

        $this->audit->log(
            'api_key.deleted',
            ApiKey::class,
            $apiKey->id,
            $before,
            null,
            $request,
        );

        return response()->json(['status' => 'revoked']);
    }
}
