<?php

namespace App\Contracts;

interface GatewaySecretRepository
{
    public function find(string $publicId): ?string;

    public function store(string $publicId, string $secret): void;

    public function clear(): void;
}
