<?php

namespace Database\Factories;

use App\Models\Gateway;
use App\Models\GatewayNonce;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GatewayNonce>
 */
class GatewayNonceFactory extends Factory
{
    protected $model = GatewayNonce::class;

    public function definition(): array
    {
        return [
            'gateway_id' => Gateway::factory(),
            'nonce' => fake()->unique()->bothify('????????????????????????????????'),
            'expires_at' => now()->addHours(1),
            'used_at' => null,
        ];
    }

    public function forGateway(Gateway $gateway): static
    {
        return $this->state(fn (array $attributes) => [
            'gateway_id' => $gateway->getKey(),
        ]);
    }

    public function used(): static
    {
        return $this->state(fn (array $attributes) => [
            'used_at' => now()->subMinutes(5),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subMinutes(5),
        ]);
    }
}
