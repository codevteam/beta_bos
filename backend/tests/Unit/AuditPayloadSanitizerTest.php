<?php

namespace Tests\Unit;

use App\Services\AuditPayloadSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuditPayloadSanitizerTest extends TestCase
{
    private AuditPayloadSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sanitizer = new AuditPayloadSanitizer;
    }

    public function test_redacts_sensitive_keys_at_top_level(): void
    {
        $result = $this->sanitizer->sanitize([
            'email' => 'owner@example.test',
            'password' => 'secret123',
            'api_key' => 'abc',
        ]);

        $this->assertSame('owner@example.test', $result['email']);
        $this->assertSame(AuditPayloadSanitizer::REDACTED, $result['password']);
        $this->assertSame(AuditPayloadSanitizer::REDACTED, $result['api_key']);
    }

    public function test_redacts_nested_sensitive_keys(): void
    {
        $result = $this->sanitizer->sanitize([
            'value_json' => [
                'contact' => ['phone' => '09120000000'],
                'gateway_credentials' => ['secret' => 'pay-secret'],
            ],
            'headers' => [
                'authorization' => 'Bearer token',
            ],
        ]);

        $this->assertSame(AuditPayloadSanitizer::REDACTED, $result['value_json']['gateway_credentials']);
        $this->assertSame(AuditPayloadSanitizer::REDACTED, $result['headers']['authorization']);
        $this->assertSame('09120000000', $result['value_json']['contact']['phone']);
    }

    #[DataProvider('deniedKeyProvider')]
    public function test_redacts_denied_keys_case_insensitively(string $key): void
    {
        $payload = [$key => 'leak'];
        $result = $this->sanitizer->sanitize($payload);

        $this->assertSame(AuditPayloadSanitizer::REDACTED, $result[$key]);
    }

    public static function deniedKeyProvider(): array
    {
        return [
            ['password'],
            ['Password'],
            ['STORAGE_KEY'],
            ['refresh_token'],
            ['verification_token'],
        ];
    }

    public function test_returns_null_for_null_payload(): void
    {
        $this->assertNull($this->sanitizer->sanitize(null));
    }
}
