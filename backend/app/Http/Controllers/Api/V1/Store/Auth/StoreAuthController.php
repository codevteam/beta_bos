<?php

namespace App\Http\Controllers\Api\V1\Store\Auth;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class StoreAuthController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function login(Request $request): JsonResponse
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::query()->where('email', mb_strtolower($data['email']))->first();

        if ($user === null || $user->status !== UserStatus::Active || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        // Check if user has active membership in this tenant
        $membership = $user->memberships()
            ->where('tenant_id', $this->context->id())
            ->where('status', 'active')
            ->first();

        if ($membership === null) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        if ($user->is_platform_admin) {
            abort(403);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'mobile']),
            'membership' => [
                'tenant_id' => $membership->tenant_id,
                'role' => $membership->role->value,
            ],
        ]);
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
