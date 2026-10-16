<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\GatewayTestHelper;
use Tests\TestCase;

class DomainAwareAcceptanceTest extends TestCase
{
    use GatewayTestHelper, RefreshDatabase;

    #[Test]
    public function site_registration_works_from_beta_bos_test_host(): void
    {
        $host = 'beta-bos.test';
        $registerPayload = [
            'store_name' => 'Domain Aware Store',
            'manager_first_name' => 'Domain',
            'manager_last_name' => 'Aware',
            'email' => 'domain-aware@example.test',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ];

        $response = $this->withHeaders(['Host' => $host])
            ->post('http://'.$host.'/api/v1/store/register', $registerPayload);

        $response->assertOk()
            ->assertJsonStructure([
                'message',
                'api_key',
                'tenant' => ['id', 'slug', 'name'],
                'user' => ['id', 'name', 'email', 'mobile'],
            ]);

        $tenantId = $response->json('tenant.id');
        $userId = $response->json('user.id');

        $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'slug' => 'store-'.$userId]);
        $this->assertDatabaseHas('domains', ['host' => 'store-'.$userId.'.beta-bos.test', 'type' => 'subdomain']);
        $this->assertDatabaseHas('domains', ['host' => 'panel.store-'.$userId.'.beta-bos.test', 'type' => 'store_admin']);
        $this->assertDatabaseHas('tenant_memberships', [
            'user_id' => $userId,
            'tenant_id' => $tenantId,
            'role' => 'tenant_owner',
            'status' => 'active',
        ]);
    }

    #[Test]
    public function store_admin_login_works_from_panel_tenant_host(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'store-login']);
        $panelHost = 'panel.store-login.beta-bos.test';
        $domain = Domain::factory()->for($tenant)->active()->create([
            'host' => $panelHost,
            'type' => 'store_admin',
        ]);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('password')]);
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create([
            'role' => 'tenant_owner',
            'status' => 'active',
        ]);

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

        $this->setUpGatewayForTenant($tenant);

        $loginResponse = $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'password',
        ], null, $panelHost, ['X-Store-Api-Key' => $plainKey]);

        $loginResponse->assertOk()
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('membership.tenant_id', $tenant->id)
            ->assertHeader('X-Request-Id');
    }

    #[Test]
    public function store_admin_operations_are_scoped_to_panel_tenant(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'store-ops']);
        $panelHost = 'panel.store-ops.beta-bos.test';
        $domain = Domain::factory()->for($tenant)->active()->create([
            'host' => $panelHost,
            'type' => 'store_admin',
        ]);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('password')]);
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create([
            'role' => 'tenant_owner',
            'status' => 'active',
        ]);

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

        $this->setUpGatewayForTenant($tenant);

        $loginResponse = $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'password',
        ], null, $panelHost, ['X-Store-Api-Key' => $plainKey]);

        $loginResponse->assertOk();

        dump('DomainAware login response cookies:', $loginResponse->headers->getCookies());

        $categoryResponse = $this->gatewayRequest('POST', '/api/v1/store/categories', $tenant, [
            'name' => 'Panel Category',
            'slug' => 'panel-category',
        ], null, $panelHost, ['X-Store-Api-Key' => $plainKey]);

        dump('DomainAware categories response cookies:', $categoryResponse->headers->getCookies());

        $categoryResponse->assertCreated();

        $this->assertDatabaseHas('categories', [
            'id' => $categoryResponse->json('id'),
            'tenant_id' => $tenant->id,
            'name' => 'Panel Category',
        ]);
    }

    #[Test]
    public function api_key_rotation_invalidates_previous_key(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'rotation-domain']);
        $panelHost = 'panel.rotation-domain.beta-bos.test';
        $domain = Domain::factory()->for($tenant)->active()->create([
            'host' => $panelHost,
            'type' => 'store_admin',
        ]);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('password')]);
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create([
            'role' => 'tenant_owner',
            'status' => 'active',
        ]);

        $oldPlainKey = 'sk_old_'.bin2hex(random_bytes(16));
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Old Key',
            'key_hash' => ApiKey::hashKey($oldPlainKey),
            'key_prefix' => substr($oldPlainKey, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $this->setUpGatewayForTenant($tenant);

        $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'password',
        ], null, $panelHost, ['X-Store-Api-Key' => $oldPlainKey])
            ->assertOk();

        $rotateResponse = $this->gatewayRequest('POST', '/api/v1/store/auth/rotate', $tenant, [
            'current_api_key' => $oldPlainKey,
        ], null, $panelHost, ['X-Store-Api-Key' => $oldPlainKey]);

        $rotateResponse->assertOk()
            ->assertJsonStructure(['message', 'api_key', 'tenant' => ['id', 'slug', 'name']]);

        $newApiKey = $rotateResponse->json('api_key');

        $this->gatewayRequest('GET', '/api/v1/store/info', $tenant, [], null, $panelHost, ['X-Store-Api-Key' => $oldPlainKey])
            ->assertUnauthorized();

        $this->gatewayRequest('GET', '/api/v1/store/info', $tenant, [], null, $panelHost, ['X-Store-Api-Key' => $newApiKey])
            ->assertOk();
    }

    #[Test]
    public function frontend_bundles_do_not_contain_hardcoded_secrets(): void
    {
        $projectRoot = dirname(__DIR__, 3);
        $apps = [
            $projectRoot.'/apps/site/dist',
            $projectRoot.'/apps/storefront/dist',
            $projectRoot.'/apps/store-admin/dist',
            $projectRoot.'/apps/platform-admin/dist',
        ];

        foreach ($apps as $appPath) {
            if (! is_dir($appPath)) {
                $this->markTestIncomplete("Build output not found at {$appPath}");
            }

            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($appPath, \RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if ($file->getExtension() !== 'js' && $file->getExtension() !== 'css') {
                    continue;
                }

                $content = file_get_contents($file->getPathname());

                $this->assertFalse(
                    preg_match('/sk_(live|test)_[A-Za-z0-9]{20,}/', $content) === 1,
                    "Found hardcoded API key in {$file->getPathname()}"
                );

                $this->assertFalse(
                    preg_match('/Bearer\s+[A-Za-z0-9\-_\.]{20,}/', $content) === 1,
                    "Found hardcoded Bearer token in {$file->getPathname()}"
                );

                $this->assertFalse(
                    preg_match('/storage_key["\']?\s*[:=]\s*["\'][^"\']{8,}["\']/', $content) === 1,
                    "Found hardcoded storage key in {$file->getPathname()}"
                );
            }
        }
    }
}
