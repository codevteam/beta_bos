<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Services\AuditLogger;
use App\Tenancy\HostNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DomainController extends Controller
{
    public function __construct(
        private readonly HostNormalizer $hostNormalizer,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * List domains for the resolved tenant.
     */
    public function index(Request $request): JsonResponse
    {
        $domains = Domain::query()
            ->where('tenant_id', $request->attributes->get('currentMembership')->tenant_id)
            ->get()
            ->map(fn ($d) => [
                'id' => $d->id,
                'host' => $d->host,
                'type' => $d->type,
                'is_primary' => $d->is_primary,
                'status' => $d->status,
                'verified_at' => $d->verified_at?->toIso8601String(),
            ]);

        return response()->json(['domains' => $domains]);
    }

    /**
     * Register a new domain for the tenant.
     *
     * Custom domains start as `pending_verification`. The tenant (or platform
     * team) must configure the DNS record before verification. Subdomains are
     * auto-verified if they match `<slug>.<PLATFORM_BASE_DOMAIN>`.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'in:subdomain,custom'],
        ]);

        $membership = $request->attributes->get('currentMembership');
        $normalisedHost = $this->hostNormalizer->normalize($data['host']);

        if ($normalisedHost === null) {
            throw ValidationException::withMessages(['host' => ['Invalid domain format.']]);
        }

        $alreadyExists = Domain::withoutGlobalScopes()
            ->where('host', $normalisedHost)
            ->exists();

        if ($alreadyExists) {
            throw ValidationException::withMessages(['host' => ['This domain is already registered.']]);
        }

        $type = $data['type'] ?? 'custom';
        $baseDomain = rtrim(config('tenancy.base_domain', ''), '.');
        $tenantSlug = $membership->tenant?->slug ?? '';
        $isAutoVerified = $type === 'subdomain'
            && $normalisedHost === $tenantSlug.'.'.$baseDomain;

        $domain = DB::transaction(function () use ($membership, $normalisedHost, $type, $isAutoVerified, $request): Domain {
            $domain = Domain::create([
                'tenant_id' => $membership->tenant_id,
                'host' => $normalisedHost,
                'type' => $type,
                'is_primary' => false,
                'verification_token' => $isAutoVerified ? null : (string) Str::uuid(),
                'verified_at' => $isAutoVerified ? now() : null,
                'status' => $isAutoVerified ? 'active' : 'pending_verification',
            ]);

            $this->audit->log(
                'domain.registered',
                Domain::class,
                $domain->getKey(),
                null,
                $domain->only(['id', 'host', 'type', 'status']),
                $request,
            );

            return $domain;
        });

        return response()->json([
            'id' => $domain->id,
            'host' => $domain->host,
            'type' => $domain->type,
            'status' => $domain->status,
            'verification_token' => $domain->verification_token,
            'verified_at' => $domain->verified_at?->toIso8601String(),
        ], 201);
    }

    /**
     * Update a domain's primary flag or trigger verification status refresh.
     */
    public function update(Request $request, Domain $domain): JsonResponse
    {
        // Ensure the domain belongs to the resolved tenant (IDOR protection).
        $membership = $request->attributes->get('currentMembership');
        if ($domain->tenant_id !== $membership->tenant_id) {
            abort(404);
        }

        $data = $request->validate([
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $before = $domain->only(['is_primary', 'status']);

        DB::transaction(function () use ($membership, $domain, $data, $before, $request): void {
            if (array_key_exists('is_primary', $data) && $data['is_primary']) {
                Domain::query()
                    ->where('tenant_id', $membership->tenant_id)
                    ->where('id', '!=', $domain->getKey())
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);

                $domain->update(['is_primary' => true]);
            }

            $after = $domain->only(['is_primary', 'status']);

            $this->audit->log(
                'domain.updated',
                Domain::class,
                $domain->getKey(),
                $before,
                $after,
                $request,
            );
        });

        return response()->json([
            'id' => $domain->id,
            'host' => $domain->host,
            'type' => $domain->type,
            'is_primary' => $domain->is_primary,
            'status' => $domain->status,
            'verified_at' => $domain->verified_at?->toIso8601String(),
        ]);
    }
}
