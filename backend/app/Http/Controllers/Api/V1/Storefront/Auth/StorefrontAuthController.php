<?php

namespace App\Http\Controllers\Api\V1\Storefront\Auth;

use App\Enums\MembershipRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorefrontLoginRequest;
use App\Http\Requests\StorefrontRegisterRequest;
use App\Models\TenantMembership;
use App\Models\User;
use App\Models\UserIdentity;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class StorefrontAuthController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function register(StorefrontRegisterRequest $request): JsonResponse
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        $data = $request->validated();
        $email = mb_strtolower($data['email']);
        $tenantId = $this->context->id();

        $user = User::query()->where('email', $email)->first();

        if ($user !== null && $user->is_platform_admin) {
            abort(403);
        }

        $created = false;

        if ($user === null) {
            $user = User::create([
                'name' => trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')),
                'first_name' => $data['first_name'] ?? null,
                'last_name' => $data['last_name'] ?? null,
                'email' => $email,
                'mobile' => $data['mobile'] ?? null,
                'password' => Hash::make($data['password']),
            ]);
            $created = true;
        }

        // The customer is scoped to the tenant resolved from the host. A user
        // who already belongs to this tenant (any active role) keeps their
        // membership; otherwise a customer membership is created here.
        $membership = $user->memberships()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->first();

        if ($membership === null) {
            TenantMembership::create([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'role' => MembershipRole::Customer->value,
                'status' => 'active',
            ]);
            $created = true;
        }

        UserIdentity::firstOrCreate(
            ['identity_key' => $this->customerIdentityKey($tenantId, $email)],
            [
                'user_id' => $user->id,
                'tenant_id' => $tenantId,
                'type' => 'customer',
                'status' => 'active',
            ],
        );

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'mobile']),
        ], $created ? 201 : 200);
    }

    public function login(StorefrontLoginRequest $request): JsonResponse
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        $data = $request->validated();
        $user = User::query()->where('email', mb_strtolower($data['email']))->first();

        if ($user === null || $user->status !== UserStatus::Active || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        if ($user->is_platform_admin) {
            abort(403);
        }

        // Customers are scoped to the tenant resolved from the current host.
        // Without an active membership in that tenant, the login must not succeed.
        $membership = $user->memberships()
            ->where('tenant_id', $this->context->id())
            ->where('status', 'active')
            ->first();

        if ($membership === null) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'mobile']),
        ]);
    }

    private function customerIdentityKey(int $tenantId, string $email): string
    {
        return hash('sha256', 'customer:'.$tenantId.':'.$email);
    }

    public function logout(Request $request): JsonResponse
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(status: 204);
    }
}
