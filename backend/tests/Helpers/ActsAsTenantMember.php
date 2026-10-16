<?php

namespace Tests\Helpers;

use App\Enums\MembershipRole;
use App\Models\ApiKey;
use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;

/**
 * Test helpers for spinning up a tenant + member + auth token + API key + gateway.
 * Uses GatewayTestHelper for standardized gateway authentication.
 */
trait ActsAsTenantMember
{
    use GatewayTestHelper;

    protected array $tenantHosts = [];

    protected array $apiKeys = [];

    /**
     * @return array{0: Tenant, 1: User, 2: TenantMembership, 3: string, 4: string}
     *                                                                              [tenant, user, membership, bearer-token, api-key]
     */
    protected function setUpTenantMember(MembershipRole $role = MembershipRole::TenantOwner, ?Tenant $tenant = null): array
    {
        $createStore = $tenant === null;
        $tenant ??= Tenant::factory()->create();

        if ($createStore) {
            Store::factory()->for($tenant)->create();
        }

        $baseDomain = rtrim(config('tenancy.base_domain', 'beta-bos.test'), '.');
        $host = $tenant->slug.'.'.$baseDomain;

        $this->tenantHosts[$tenant->id] = $host;

        if ($createStore) {
            Domain::factory()->for($tenant)->active()->create([
                'host' => $host,
                'type' => 'subdomain',
                'is_primary' => true,
            ]);
        }

        $user = User::factory()->create();
        $membership = TenantMembership::factory()
            ->for($tenant)
            ->for($user, 'user')
            ->create(['role' => $role, 'status' => 'active']);

        $token = $user->createToken('test')->plainTextToken;

        $plainKey = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $this->apiKeys[$tenant->id] = $plainKey;

        // Provision gateway for this tenant
        $this->setUpGatewayForTenant($tenant);

        return [$tenant, $user, $membership, $token, $plainKey];
    }

    protected function tenantHost(): string
    {
        return ! empty($this->tenantHosts) ? end($this->tenantHosts) : '';
    }

    protected function apiKeyForTenant(int $tenantId): string
    {
        return $this->apiKeys[$tenantId] ?? '';
    }

    protected function absoluteUrl(string $uri, string $host): string
    {
        if (preg_match('#^https?://#i', $uri)) {
            return $uri;
        }

        $path = str_starts_with($uri, '/') ? $uri : '/'.$uri;

        return 'http://'.$host.$path;
    }

    protected function authHeader(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    /**
     * @deprecated Use gatewayRequest() for authenticated requests or browserRequest() for direct browser access tests.
     * This method is kept for backward compatibility with existing tests.
     */
    protected function tenantRequest(string $method, string $uri, array $data = [], ?string $token = null, ?string $host = null, array $extraHeaders = [])
    {
        // Auto-register host if not already registered
        if ($host !== null && ! in_array($host, $this->tenantHosts, true)) {
            // Try to find tenant by host
            $tenant = Domain::where('host', $host)->where('status', 'active')->first()?->tenant;
            if ($tenant !== null && ! isset($this->tenantHosts[$tenant->id])) {
                $this->tenantHosts[$tenant->id] = $host;
                // Ensure gateway is provisioned for this tenant
                $this->setUpGatewayForTenant($tenant);
            }
        }

        // Default to the last registered host if not provided
        $host ??= $this->tenantHost();

        return $this->gatewayRequest($method, $uri, null, $data, $token, $host, $extraHeaders);
    }
}
