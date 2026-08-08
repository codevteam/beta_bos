<?php

namespace App\Services;

/**
 * Recursively redacts sensitive keys from audit payloads before persistence.
 *
 * Deny-listed keys are replaced with a fixed mask; nested arrays and objects
 * are walked in depth. Callers should still prefer passing minimal snapshots.
 */
class AuditPayloadSanitizer
{
    public const REDACTED = '[REDACTED]';

    /**
     * Keys matched case-insensitively at any nesting depth.
     *
     * @var list<string>
     */
    private const DENY_LIST = [
        'password',
        'password_confirmation',
        'secret',
        'token',
        'access_token',
        'refresh_token',
        'api_key',
        'apikey',
        'authorization',
        'bearer',
        'credential',
        'credentials',
        'storage_key',
        'private_key',
        'public_key',
        'otp',
        'pin',
        'cookie',
        'set-cookie',
        'sms_api_key',
        'sms_secret',
        'payment_secret',
        'gateway_secret',
        'gateway_credentials',
        'webhook_secret',
        'verification_token',
    ];

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    public function sanitize(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        return $this->sanitizeValue($payload);
    }

    /**
     * Sanitize a mixed value (scalar, array, or nested array).
     * Public wrapper so callers can sanitize non-array values (e.g., IPs, headers).
     */
    public function sanitizeMixed(mixed $value): mixed
    {
        return $this->sanitizeValue($value);
    }

    private function sanitizeValue(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $isList = array_is_list($value);
        $result = [];

        foreach ($value as $key => $item) {
            if (is_string($key) && $this->isDeniedKey($key)) {
                $result[$key] = self::REDACTED;

                continue;
            }

            $result[$key] = is_array($item) ? $this->sanitizeValue($item) : $item;
        }

        return $isList ? array_values($result) : $result;
    }

    private function isDeniedKey(string $key): bool
    {
        $normalised = strtolower($key);

        foreach (self::DENY_LIST as $denied) {
            if ($normalised === $denied || str_contains($normalised, $denied)) {
                return true;
            }
        }

        return false;
    }
}
