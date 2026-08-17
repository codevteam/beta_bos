<?php

namespace App\Http\Controllers\Api\V1\Store\Auth;

use App\Enums\MembershipRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLoginRequest;
use App\Http\Requests\StoreRegisterRequest;
use App\Models\ApiKey;
use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StoreAuthController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function login(StoreLoginRequest $request): JsonResponse
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        $data = $request->validated();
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

    public function register(StoreRegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $managerName = trim($data['manager_first_name'].' '.$data['manager_last_name']);

        $user = User::create([
            'name' => $managerName,
            'first_name' => $data['manager_first_name'],
            'last_name' => $data['manager_last_name'],
            'email' => mb_strtolower($data['email']),
            'password' => Hash::make($data['password']),
        ]);
        $slug = 'store-'.$user->id;

        $tenant = Tenant::create([
            'slug' => $slug,
            'name' => $data['store_name'],
            'status' => 'active',
        ]);

        Domain::create([
            'tenant_id' => $tenant->id,
            'host' => $slug.'.'.config('tenancy.base_domain', 'beta-bos.test'),
            'type' => 'subdomain',
            'is_primary' => true,
            'status' => 'active',
            'verified_at' => now(),
            'verification_token' => null,
        ]);

        Store::create([
            'tenant_id' => $tenant->id,
            'name' => $data['store_name'],
            'legal_name' => $data['store_name'],
            'status' => 'active',
        ]);

        TenantMembership::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => MembershipRole::TenantOwner->value,
            'status' => 'active',
        ]);

        $plainKey = ApiKey::generateKey();
        $keyHash = ApiKey::hashKey($plainKey);
        $keyPrefix = substr($plainKey, 0, 16);

        $apiKey = ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Default Store Key',
            'key_hash' => $keyHash,
            'key_prefix' => $keyPrefix,
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        Log::info('Store api_key generated', [
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'api_key' => $plainKey,
            'key_prefix' => $keyPrefix,
        ]);

        return response()->json([
            'message' => 'Store registered successfully. Use the api_key to access the store admin.',
            'api_key' => $plainKey,
            'tenant' => [
                'id' => $tenant->id,
                'slug' => $tenant->slug,
                'name' => $tenant->name,
            ],
            'user' => $user->only(['id', 'name', 'email', 'mobile']),
        ]);
    }
}
