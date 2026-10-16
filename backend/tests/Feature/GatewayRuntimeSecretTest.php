<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Contracts\GatewaySecretRepository;
use App\Models\Domain;
use App\Models\Gateway;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GatewayRuntimeSecretTest extends TestCase
{
    use RefreshDatabase;

    private array $envBackup = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['GATEWAY_SECRETS', 'GATEWAY_PROVISION_PUBLIC_ID', 'GATEWAY_PROVISION_SECRET'] as $key) {
            $this->envBackup[$key] = [
                'env' => $_ENV[$key] ?? null,
                'server' => $_SERVER[$key] ?? null,
                'putenv' => getenv($key),
            ];
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->envBackup as $key => $previous) {
            if ($previous['env'] === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $previous['env'];
            }

            if ($previous['server'] === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $previous['server'];
            }

            if ($previous['putenv'] === false) {
                putenv($key);
            } else {
                putenv($key.'='.$previous['putenv']);
            }
        }

        parent::tearDown();
    }

    private function setEnv(string $key, string $value): void
    {
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        putenv($key.'='.$value);
    }

    #[Test]
    public function gateway_secrets_are_hydrated_from_runtime_env_only(): void
    {
        $this->setEnv('GATEWAY_SECRETS', json_encode([
            'gw_runtime00000000000000000000001' => 'runtime-secret-one',
            'gw_runtime00000000000000000000002' => 'runtime-secret-two',
        ]));

        $this->app->forgetInstance(GatewaySecretRepository::class);

        $repository = app(GatewaySecretRepository::class);

        $this->assertSame('runtime-secret-one', $repository->find('gw_runtime00000000000000000000001'));
        $this->assertSame('runtime-secret-two', $repository->find('gw_runtime00000000000000000000002'));
        $this->assertNull($repository->find('gw_unknown000000000000000000000001'));
    }

    #[Test]
    public function invalid_or_empty_gateway_secrets_env_is_ignored(): void
    {
        $this->setEnv('GATEWAY_SECRETS', 'not-json');

        $this->app->forgetInstance(GatewaySecretRepository::class);

        $repository = app(GatewaySecretRepository::class);

        $this->assertNull($repository->find('gw_anything0000000000000000000001'));

        $this->setEnv('GATEWAY_SECRETS', json_encode(['gw_bad0000000000000000000000001' => '']));

        $this->app->forgetInstance(GatewaySecretRepository::class);

        $this->assertNull(app(GatewaySecretRepository::class)->find('gw_bad0000000000000000000000001'));
    }

    #[Test]
    public function provision_command_creates_gateway_and_domain_bindings(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'store1']);

        $publicId = 'gw_provisiontest00000000000000000001';
        $secret = 'provision-secret-0123456789abcdef0123456789abcdef';

        $this->setEnv('GATEWAY_PROVISION_PUBLIC_ID', $publicId);
        $this->setEnv('GATEWAY_PROVISION_SECRET', $secret);

        $this->artisan('gateway:provision', [
            'tenant' => 'store1',
            '--host' => ['store1.test', 'panel.store1.test'],
            '--name' => 'store1 gateway',
        ])->assertSuccessful();

        $gateway = Gateway::query()->where('public_id', $publicId)->firstOrFail();

        $this->assertSame($tenant->id, $gateway->tenant_id);
        $this->assertSame('active', $gateway->status);
        $this->assertTrue(Hash::check($secret, $gateway->secret_hash));

        foreach (['store1.test', 'panel.store1.test'] as $host) {
            // The tenant scope requires a resolved context which provisioning
            // does not run under, so assert on the rows without global scopes.
            $domain = Domain::query()->withoutGlobalScopes()->where('host', $host)->firstOrFail();

            $this->assertSame($tenant->id, $domain->tenant_id);
            $this->assertSame('active', $domain->status);
            $this->assertNotNull($domain->verified_at);
        }

        // Re-provisioning must update the same gateway and domain rows.
        $this->artisan('gateway:provision', [
            'tenant' => 'store1',
            '--host' => ['store1.test', 'panel.store1.test'],
        ])->assertSuccessful();

        $this->assertSame(1, Gateway::query()->where('public_id', $publicId)->count());
        $this->assertSame(
            2,
            Domain::query()->withoutGlobalScopes()->whereIn('host', ['store1.test', 'panel.store1.test'])->count(),
        );
    }

    #[Test]
    public function provision_command_fails_without_runtime_credentials(): void
    {
        Tenant::factory()->create(['slug' => 'store1']);

        $this->artisan('gateway:provision', ['tenant' => 'store1'])->assertFailed();

        $this->assertSame(0, Gateway::query()->count());
    }

    #[Test]
    public function provision_command_fails_for_unknown_tenant(): void
    {
        $this->setEnv('GATEWAY_PROVISION_PUBLIC_ID', 'gw_provisiontest00000000000000000002');
        $this->setEnv('GATEWAY_PROVISION_SECRET', 'provision-secret-0123456789abcdef0123456789abcdef');

        $this->artisan('gateway:provision', ['tenant' => 'missing'])->assertFailed();

        $this->assertSame(0, Gateway::query()->count());
    }
}
