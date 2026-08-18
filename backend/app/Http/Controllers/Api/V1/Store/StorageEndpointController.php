<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\TenantStorageEndpointRequest;
use App\Models\TenantStorageEndpoint;
use Illuminate\Http\JsonResponse;

class StorageEndpointController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'endpoints' => TenantStorageEndpoint::query()->get()->map(fn (TenantStorageEndpoint $endpoint) => [
                'id' => $endpoint->id,
                'endpoint_url' => $endpoint->endpoint_url,
                'provider' => $endpoint->provider,
                'status' => $endpoint->status,
            ]),
        ]);
    }

    public function store(TenantStorageEndpointRequest $request): JsonResponse
    {
        $endpoint = TenantStorageEndpoint::create($request->validated());

        return response()->json([
            'id' => $endpoint->id,
            'endpoint_url' => $endpoint->endpoint_url,
            'provider' => $endpoint->provider,
            'status' => $endpoint->status,
        ], 201);
    }

    public function destroy(TenantStorageEndpoint $endpoint): JsonResponse
    {
        $endpoint->update(['status' => 'disabled']);

        return response()->json(['status' => 'disabled']);
    }
}
