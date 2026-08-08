<?php

namespace App\Infrastructure\Security;

use App\Contracts\IntegritySigner;
use Illuminate\Support\Facades\Log;

/**
 * Ed25519-based integrity signer using PHP Sodium.
 *
 * In production, the private key MUST be stored in a secret manager / HSM and
 * injected via configuration. The key is NEVER written to the database, logs,
 * or repository.
 */
class Ed25519IntegritySigner implements IntegritySigner
{
    private readonly string $privateKey;

    private readonly string $publicKey;

    private readonly string $keyId;

    public function __construct()
    {
        $keyPairHex = config('services.integrity.key_pair');
        $expectedKeyId = config('services.integrity.key_id');

        if (! $keyPairHex) {
            if (config('app.env') === 'production') {
                throw new \RuntimeException('Integrity key pair is not configured. Set services.integrity.key_pair in production.');
            }

            Log::warning(
                'Integrity signer is using an ephemeral key pair. Configure services.integrity.key_pair for production.',
            );

            $keyPair = \sodium_crypto_sign_keypair();
        } else {
            try {
                $keyPair = \sodium_hex2bin($keyPairHex);
            } catch (\Throwable $e) {
                throw new \InvalidArgumentException('Invalid integrity key pair format. Expected 96-byte Ed25519 key pair as hex.', 0, $e);
            }

            if ($keyPair === false || strlen($keyPair) !== 96) {
                throw new \InvalidArgumentException('Invalid integrity key pair format. Expected 96-byte Ed25519 key pair as hex.');
            }
        }

        $this->privateKey = \sodium_crypto_sign_secretkey($keyPair);
        $this->publicKey = \sodium_crypto_sign_publickey($keyPair);
        $derivedKeyId = \sodium_bin2hex(\sodium_crypto_generichash($this->publicKey));

        if ($expectedKeyId !== null && ! hash_equals($derivedKeyId, $expectedKeyId)) {
            throw new \RuntimeException('Configured integrity key_id does not match the provided key pair.');
        }

        $this->keyId = $derivedKeyId;
    }

    public function sign(array $payload): array
    {
        $canonical = $this->canonicalJson($payload);
        $digest = hash('sha256', $canonical);

        $signature = \sodium_crypto_sign_detached($digest, $this->privateKey);
        $signatureBase64 = base64_encode($signature);

        return [
            'digest' => $digest,
            'signature' => $signatureBase64,
            'key_id' => $this->keyId,
        ];
    }

    public function verify(array $payload, string $digest, string $signature, string $keyId): bool
    {
        if (! hash_equals($this->keyId, $keyId)) {
            return false;
        }

        $canonical = $this->canonicalJson($payload);
        $expectedDigest = hash('sha256', $canonical);

        if (! hash_equals($expectedDigest, $digest)) {
            return false;
        }

        $signatureBytes = base64_decode($signature, true);

        if ($signatureBytes === false) {
            return false;
        }

        return \sodium_crypto_sign_verify_detached($signatureBytes, $digest, $this->publicKey);
    }

    /**
     * Produce a deterministic JSON representation by recursively sorting keys.
     *
     * PHP 8.4 removed the JSON_SORT_KEYS flag, so we sort the array ourselves.
     */
    private function canonicalJson(array $payload): string
    {
        return json_encode(
            $this->sortKeysRecursive($payload),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    private function sortKeysRecursive(array $data): array
    {
        ksort($data);

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sortKeysRecursive($value);
            }
        }

        return $data;
    }
}
