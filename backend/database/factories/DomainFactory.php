<?php

namespace Database\Factories;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Domain>
 */
class DomainFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'host' => fake()->unique()->domainName(),
            'type' => 'custom',
            'is_primary' => false,
            'verification_token' => (string) Str::uuid(),
            'verified_at' => null,
            'status' => 'pending_verification',
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'active',
            'verified_at' => now(),
            'verification_token' => null,
        ]);
    }

    public function subdomain(string $slug): static
    {
        $baseDomain = config('tenancy.base_domain', 'beta-bos.test');

        return $this->state(fn (array $attributes) => [
            'type' => 'subdomain',
            'host' => $slug.'.'.$baseDomain,
            'status' => 'active',
            'verified_at' => now(),
            'verification_token' => null,
            'is_primary' => true,
        ]);
    }
}
