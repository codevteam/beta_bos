<?php

namespace App\Infrastructure\Persistence;

use App\Contracts\GatewaySecretRepository;

class ArrayGatewaySecretRepository implements GatewaySecretRepository
{
    private array $secrets = [];

    public function find(string $publicId): ?string
    {
        return $this->secrets[$publicId] ?? null;
    }

    public function store(string $publicId, string $secret): void
    {
        $this->secrets[$publicId] = $secret;
    }

    public function clear(): void
    {
        $this->secrets = [];
    }
}
