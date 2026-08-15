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
 * Test helpers for spinning up a tenant + member + auth token + API key.
 */
trait ActsAsTenantMember
{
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

    protected function tenantRequest(string $method, string $uri, array $data = [], ?string $token = null, ?string $host = null, array $extraHeaders = [])
    {
        $host ??= $this->tenantHost();
        $url = $this->absoluteUrl($uri, $host);

        $headers = $extraHeaders;
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        // Extract tenant ID from host to get the API key
        $tenantId = null;
        foreach ($this->tenantHosts as $id => $h) {
            if ($h === $host) {
                $tenantId = $id;
                break;
            }
        }

        if ($tenantId !== null && isset($this->apiKeys[$tenantId])) {
            $headers['X-Store-Api-Key'] = $this->apiKeys[$tenantId];
        }

        $response = $this->json(strtoupper($method), $url, $data, $headers);

        auth()->forgetGuards();

        return $response;
    }

    private function absoluteUrl(string $uri, string $host): string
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
}
