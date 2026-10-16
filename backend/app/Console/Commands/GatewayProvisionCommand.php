<?php

namespace App\Console\Commands;

use App\Models\Domain;
use App\Models\Gateway;
use App\Models\Store;
use App\Models\Tenant;
use Illuminate\Console\Command;

class GatewayProvisionCommand extends Command
{
    protected $signature = 'gateway:provision
                            {tenant : Tenant slug that owns the gateway}
                            {--host=* : Store hosts bound to this gateway}
                            {--name= : Human readable gateway name}
                            {--ensure-tenant : Create the tenant and its store when missing (development bootstrap)}';

    protected $description = 'Provision a store gateway credential from runtime env (GATEWAY_PROVISION_PUBLIC_ID / GATEWAY_PROVISION_SECRET)';

    public function handle(): int
    {
        $publicId = (string) (getenv('GATEWAY_PROVISION_PUBLIC_ID') ?: env('GATEWAY_PROVISION_PUBLIC_ID'));
        $secret = (string) (getenv('GATEWAY_PROVISION_SECRET') ?: env('GATEWAY_PROVISION_SECRET'));

        if ($publicId === '' || $secret === '') {
            $this->error('Set GATEWAY_PROVISION_PUBLIC_ID and GATEWAY_PROVISION_SECRET for this command invocation only.');

            return self::FAILURE;
        }

        $slug = (string) $this->argument('tenant');

        $tenant = Tenant::query()->where('slug', $slug)->first();

        if ($tenant === null && $this->option('ensure-tenant')) {
            $tenant = Tenant::factory()->create([
                'slug' => $slug,
                'name' => $slug,
                'status' => 'active',
            ]);
            Store::factory()->for($tenant)->create();
        }

        if ($tenant === null) {
            $this->error(sprintf('Tenant [%s] not found.', $slug));

            return self::FAILURE;
        }

        $gateway = Gateway::query()->updateOrCreate(
            ['public_id' => $publicId],
            [
                'tenant_id' => $tenant->id,
                'secret_hash' => Gateway::hashSecret($secret),
                'secret_prefix' => substr($secret, 0, 16),
                'name' => (string) ($this->option('name') ?: 'store-gateway'),
                'status' => 'active',
                'scopes' => null,
                'expires_at' => null,
            ],
        );

        $hosts = (array) $this->option('host');

        foreach ($hosts as $host) {
            $host = strtolower(trim((string) $host, '.'));

            if ($host === '') {
                continue;
            }

            Domain::query()->withoutGlobalScopes()->updateOrCreate(
                ['host' => $host],
                [
                    'tenant_id' => $tenant->id,
                    'type' => 'custom',
                    'is_primary' => false,
                    'verification_token' => null,
                    'verified_at' => now(),
                    'status' => 'active',
                ],
            );
        }

        // The raw secret is never printed: it only exists in the runtime env
        // of this process and in the secret repository of the store gateway.
        $this->info(sprintf(
            'Gateway [%s] provisioned for tenant [%s] with %d bound hosts.',
            $gateway->public_id,
            $tenant->slug,
            count($hosts),
        ));

        return self::SUCCESS;
    }
}
