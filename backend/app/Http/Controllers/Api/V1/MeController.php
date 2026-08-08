<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Returns the authenticated user's identity and their active memberships
     * across tenants, along with the currently resolved tenant (if any).
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $memberships = $user->memberships()
            ->withoutGlobalScopes() // /me has no tenant context
            ->where('status', 'active')
            ->with('tenant')
            ->get()
            ->map(fn ($m) => [
                'tenant_id' => $m->tenant_id,
                'tenant_name' => $m->tenant?->name,
                'tenant_slug' => $m->tenant?->slug,
                'role' => $m->role->value,
            ]);

        $data = [
            'id' => $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'is_platform_admin' => $user->is_platform_admin,
            'memberships' => $memberships,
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
