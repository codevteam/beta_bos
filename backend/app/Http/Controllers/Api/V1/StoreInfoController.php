<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreInfoController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function __invoke(Request $request): JsonResponse
    {
        $tenant = $this->context->tenant();

        return response()->json([
            'id' => $tenant->getKey(),
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'host' => $request->getHost(),
        ]);
    }
}
