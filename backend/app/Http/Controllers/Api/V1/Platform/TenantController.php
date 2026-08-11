<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Enums\MembershipRole;
use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\AuditLogger;
use App\Tenancy\HostNormalizer;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TenantController extends Controller
{
    public function __construct(
        private readonly HostNormalizer $hostNormalizer,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    /**
     * List all tenants (platform admin only).
     */
    public function index(): JsonResponse
    {
        $tenants = Tenant::query()
            ->orderBy('id')
            ->get()
            ->map(fn (Tenant $tenant) => $tenant->only(['id', 'slug', 'name', 'status', 'created_at', 'updated_at']));

        return response()->json(['tenants' => $tenants]);
    }

    /**
     * Create a new tenant, its store, subdomain, and the initial owner.
     *
     * This is the only way tenants are created in MVP (no self-service).
     * The owner user must already exist; if not, 422 is returned.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'alpha_dash', 'max:50', 'unique:tenants'],
            'name' => ['required', 'string', 'max:200'],
            'owner_email' => ['required', 'email', 'exists:users,email'],
            'store_name' => ['required', 'string', 'max:200'],
            'timezone' => ['nullable', 'string', 'max:50'],
            'locale' => ['nullable', 'string', 'max:10'],
        ]);

        $baseDomain = config('tenancy.base_domain');
        if ($baseDomain === null) {
            throw new \RuntimeException('PLATFORM_BASE_DOMAIN is not configured.');
        }

        $subdomain = $data['slug'].'.'.rtrim($baseDomain, '.');
        $normalisedHost = $this->hostNormalizer->normalize($subdomain);

        if ($normalisedHost === null) {
            throw ValidationException::withMessages(['slug' => ['Invalid slug for subdomain.']]);
        }

        return DB::transaction(function () use ($data, $normalisedHost, $request): JsonResponse {
            // 1. Create tenant (Tenant itself is not tenant-owned).
            $tenant = Tenant::create([
                'slug' => $data['slug'],
                'name' => $data['name'],
                'status' => 'active',
            ]);

            // 2. Bind the new tenant into the request context so that
            //    tenant-owned models (Store, Domain, TenantMembership) derive
            //    tenant_id from the context rather than accepting it from input.
            //    This is the only place tenant_id is set for the lifetime of a
            //    tenant; the context is cleared in the `finally` below.
            $this->context->set($tenant);

            try {
                // 3. Create store
                $store = Store::create([
                    'name' => $data['store_name'],
                    'status' => 'active',
                    'timezone' => $data['timezone'] ?? 'Asia/Tehran',
                    'locale' => $data['locale'] ?? 'fa',
                ]);

                // 4. Reserve subdomain
                Domain::create([
                    'host' => $normalisedHost,
                    'type' => 'subdomain',
                    'is_primary' => true,
                    'status' => 'active',
                    'verified_at' => now(),
                ]);

                // 5. Create owner membership
                $owner = User::query()->where('email', mb_strtolower($data['owner_email']))->first();
                TenantMembership::create([
                    'user_id' => $owner->getKey(),
                    'role' => MembershipRole::TenantOwner,
                    'status' => 'active',
                    'invited_by' => $request->user()->getKey(),
                ]);

                // 6. Audit
                $this->audit->log(
                    'tenant.created',
                    Tenant::class,
                    $tenant->getKey(),
                    null,
                    $tenant->only(['id', 'slug', 'name', 'status']),
                    $request,
                );

                return response()->json([
                    'tenant' => $tenant->only(['id', 'slug', 'name', 'status']),
                    'store' => $store->only(['id', 'name', 'status', 'timezone', 'locale']),
                    'subdomain' => $normalisedHost,
                    'owner' => $owner->only(['id', 'name', 'email']),
                ], 201);
            } finally {
                $this->context->clear();
            }
        });
    }
}
