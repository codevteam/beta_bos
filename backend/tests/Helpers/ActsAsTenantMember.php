<?php

namespace Tests\Helpers;

use App\Enums\MembershipRole;
use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;

/**
 * Test helpers for spinning up a tenant + member + auth token.
 *
 * Tenants are resolved from the request host by ResolveTenantFromHost in real
 * life, so tests set HTTP_HOST to the tenant's registered domain. Each tenant
 * gets an active subdomain domain record matching its slug.
 */
trait ActsAsTenantMember
{
    protected array $tenantHosts = [];

    /**
     * @return array{0: Tenant, 1: User, 2: TenantMembership, 3: string}
     *                                                                   [tenant, user, membership, bearer-token]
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

        // Track every host we create so cross-tenant tests can reference either.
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

        return [$tenant, $user, $membership, $token];
    }

    /**
     * The host of the most recently created tenant (the default for requests).
     */
    protected function tenantHost(): string
    {
        return ! empty($this->tenantHosts) ? end($this->tenantHosts) : '';
    }

    /**
     * Make a JSON request bound to the given tenant's host.
     *
     * Laravel derives the request host from the request URL, so we embed the
     * host into the URL rather than rely on server variables. The route path
     * (e.g. "/api/v1/store/settings") is preserved as-is.
     */
    protected function tenantRequest(string $method, string $uri, array $data = [], ?string $token = null, ?string $host = null, array $extraHeaders = [])
    {
        $host ??= $this->tenantHost();
        $url = $this->absoluteUrl($uri, $host);

        $headers = $extraHeaders;
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        $response = $this->json(strtoupper($method), $url, $data, $headers);

        // The Sanctum guard caches the resolved user on the guard instance for
        // the lifetime of the test, so between two requests the previously
        // authenticated user would leak into the next one. Reset guards after
        // every request so each call authenticates from its own credentials.
        auth()->forgetGuards();

        return $response;
    }

    /**
     * Build an absolute URL so Laravel picks up the host. Handles both
     * "/api/v1/..." paths and already-absolute URLs.
     */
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
