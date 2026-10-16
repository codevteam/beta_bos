<?php

namespace Tests\Helpers;

use App\Contracts\GatewaySecretRepository;
use App\Models\Gateway;
use App\Models\Tenant;

/**
 * Test helpers for gateway-signed requests.
 */
trait GatewayAuthHelper
{
    private function provisionGatewayForTenant(Tenant $tenant): Gateway
    {
        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        $gateway->update([
            'secret_hash' => Gateway::hashSecret($secret),
            'secret_prefix' => substr($secret, 0, 16),
        ]);

        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        return $gateway;
    }

    private function signGatewayRequest(Gateway $gateway, string $secret, string $method, string $path, ?int $timestamp = null, ?string $nonce = null, ?string $query = null, ?string $bodyHash = null): string
    {
        $timestamp ??= time();
        $nonce ??= bin2hex(random_bytes(32));
        $query ??= '';
        $bodyHash ??= '';

        $canonical = implode("\n", [
            $gateway->public_id,
            (string) $timestamp,
            $nonce,
            strtoupper($method),
            $path,
            $query,
            $bodyHash,
        ]);

        return base64_encode(hash_hmac('sha256', $canonical, $secret, true));
    }

    private function gatewayHeaders(Gateway $gateway, string $secret, string $method, string $path, ?string $query = null, ?string $bodyHash = null, ?string $nonce = null): array
    {
        $timestamp = time();
        $nonce ??= bin2hex(random_bytes(32));

        return [
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) $timestamp,
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $this->signGatewayRequest($gateway, $secret, $method, $path, $timestamp, $nonce, $query, $bodyHash),
        ];
    }
}
