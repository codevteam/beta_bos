<?php

namespace Database\Factories;

use App\Models\Gateway;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Gateway>
 */
class GatewayFactory extends Factory
{
    protected $model = Gateway::class;

    public function definition(): array
    {
        $publicId = Gateway::generatePublicId();

        return [
            'tenant_id' => Tenant::factory(),
            'public_id' => $publicId,
            'secret_hash' => Gateway::hashSecret('test-secret-'.$publicId),
            'secret_prefix' => substr('test-secret-'.$publicId, 0, 16),
            'name' => fake()->word().' Gateway',
            'status' => 'active',
            'scopes' => null,
            'last_used_at' => null,
            'expires_at' => null,
        ];
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (array $attributes) => [
            'tenant_id' => $tenant->getKey(),
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'revoked',
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subDay(),
        ]);
    }

    public function withScopes(array $scopes): static
    {
        return $this->state(fn (array $attributes) => [
            'scopes' => $scopes,
        ]);
    }
}
