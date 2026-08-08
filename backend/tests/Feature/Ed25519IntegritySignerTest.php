<?php

namespace Tests\Feature;

use App\Contracts\IntegritySigner;
use App\Infrastructure\Security\Ed25519IntegritySigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ed25519IntegritySignerTest extends TestCase
{
    use RefreshDatabase;

    public function test_sign_returns_digest_signature_and_key_id(): void
    {
        $signer = app(IntegritySigner::class);

        $result = $signer->sign([
            'id' => 1,
            'tenant_id' => 10,
            'event' => 'order.created',
        ]);

        $this->assertArrayHasKey('digest', $result);
        $this->assertArrayHasKey('signature', $result);
        $this->assertArrayHasKey('key_id', $result);
        $this->assertSame(64, strlen($result['digest'])); // SHA-256 hex = 64 chars
    }

    public function test_verify_validates_legitimate_signature(): void
    {
        $signer = app(IntegritySigner::class);

        $payload = ['id' => 1, 'tenant_id' => 10, 'event' => 'order.created'];
        $result = $signer->sign($payload);

        $this->assertTrue(
            $signer->verify($payload, $result['digest'], $result['signature'], $result['key_id']),
        );
    }

    public function test_verify_rejects_tampered_payload(): void
    {
        $signer = app(IntegritySigner::class);

        $payload = ['id' => 1, 'tenant_id' => 10, 'event' => 'order.created'];
        $result = $signer->sign($payload);

        $tampered = ['id' => 1, 'tenant_id' => 10, 'event' => 'order.deleted'];

        $this->assertFalse(
            $signer->verify($tampered, $result['digest'], $result['signature'], $result['key_id']),
        );
    }

    public function test_verify_rejects_wrong_digest(): void
    {
        $signer = app(IntegritySigner::class);

        $payload = ['id' => 1, 'tenant_id' => 10];
        $result = $signer->sign($payload);

        $this->assertFalse(
            $signer->verify($payload, 'deadbeef'.str_repeat('0', 56), $result['signature'], $result['key_id']),
        );
    }

    public function test_verify_rejects_wrong_key_id(): void
    {
        $signer = app(IntegritySigner::class);

        $payload = ['id' => 1, 'tenant_id' => 10, 'event' => 'order.created'];
        $result = $signer->sign($payload);

        $this->assertFalse(
            $signer->verify($payload, $result['digest'], $result['signature'], 'wrong-key-id'),
        );
    }

    public function test_production_fails_without_key_pair(): void
    {
        config([
            'services.integrity.key_pair' => null,
            'services.integrity.key_id' => null,
            'app.env' => 'production',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Integrity key pair is not configured');

        new Ed25519IntegritySigner;
    }

    public function test_invalid_key_pair_format_is_rejected(): void
    {
        config([
            'services.integrity.key_pair' => 'not-a-valid-hex',
            'services.integrity.key_id' => null,
            'app.env' => 'testing',
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid integrity key pair format');

        new Ed25519IntegritySigner;
    }

    public function test_mismatched_key_id_is_rejected(): void
    {
        $keyPair = \sodium_crypto_sign_keypair();
        $keyPairHex = \sodium_bin2hex($keyPair);

        config([
            'services.integrity.key_pair' => $keyPairHex,
            'services.integrity.key_id' => 'wrong-key-id',
            'app.env' => 'testing',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Configured integrity key_id does not match');

        new Ed25519IntegritySigner;
    }

    public function test_same_key_pair_produces_same_key_id_across_instances(): void
    {
        $keyPair = \sodium_crypto_sign_keypair();
        $keyPairHex = \sodium_bin2hex($keyPair);

        config([
            'services.integrity.key_pair' => $keyPairHex,
            'services.integrity.key_id' => null,
            'app.env' => 'testing',
        ]);

        $signer1 = new Ed25519IntegritySigner;
        $signer2 = new Ed25519IntegritySigner;

        $payload = ['id' => 1, 'tenant_id' => 10, 'event' => 'order.created'];

        $result1 = $signer1->sign($payload);
        $result2 = $signer2->sign($payload);

        $this->assertSame($result1['key_id'], $result2['key_id']);
        $this->assertTrue($signer1->verify($payload, $result2['digest'], $result2['signature'], $result2['key_id']));
        $this->assertTrue($signer2->verify($payload, $result1['digest'], $result1['signature'], $result1['key_id']));
    }
}
