<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Returns the authenticated user's identity.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = [
            'id' => $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'is_platform_admin' => $user->is_platform_admin,
        ];

        if ($this->context->hasTenant()) {
            $data['current_tenant'] = [
                'id' => $this->context->id(),
                'name' => $this->context->tenant()->name,
                'slug' => $this->context->tenant()->slug,
            ];
        }

        return response()->json($data);
    }
}
