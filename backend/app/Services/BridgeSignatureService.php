<?php

namespace App\Services;

use InvalidArgumentException;

class BridgeSignatureService
{
    public function sign(string $secret, string $method, string $path, string $timestamp, string $objectId, string $sha256, int $size): string
    {
        return hash_hmac('sha256', implode("\n", [$method, $path, $timestamp, $objectId, $sha256, (string) $size]), $secret);
    }

    public function verify(string $secret, string $method, string $path, string $timestamp, string $objectId, string $sha256, int $size, string $provided): void
    {
        $expected = $this->sign($secret, $method, $path, $timestamp, $objectId, $sha256, $size);

        if (! hash_equals($expected, $provided)) {
            throw new InvalidArgumentException('media.signature_invalid');
        }
    }

    public function verifyBridgeMetadata(string $secret, string $tenantId, string $objectId, string $sha256, int $size, string $mime, int $version, string $provided): void
    {
        $expected = hash_hmac('sha256', implode("\n", [$tenantId, $objectId, $sha256, (string) $size, $mime, (string) $version]), $secret);

        if (! hash_equals($expected, $provided)) {
            throw new InvalidArgumentException('media.signature_invalid');
        }
    }
}
