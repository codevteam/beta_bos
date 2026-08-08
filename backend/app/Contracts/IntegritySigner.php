<?php

namespace App\Contracts;

interface IntegritySigner
{
    /**
     * Compute SHA-256 digest of canonical JSON and sign it with Ed25519.
     *
     * @param  array<string, mixed>  $payload  Canonical data to sign.
     * @return array{digest: string, signature: string, key_id: string}
     */
    public function sign(array $payload): array;

    /**
     * Verify an existing signature against a payload.
     */
    public function verify(array $payload, string $digest, string $signature, string $keyId): bool;
}
