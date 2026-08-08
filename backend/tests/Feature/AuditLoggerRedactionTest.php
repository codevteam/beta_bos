<?php

namespace Tests\Feature;

use App\Contracts\HashChainService;
use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\AuditPayloadSanitizer;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class AuditLoggerRedactionTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_audit_logger_persists_redacted_payloads(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $context = app(TenantContext::class);
        $context->set($tenant);

        $logger = new AuditLogger(
            app(TenantContext::class),
            app(HashChainService::class),
            new AuditPayloadSanitizer,
        );

        $logger->log(
            'test.redaction',
            'test_subject',
            1,
            ['password' => 'before-secret', 'name' => 'before'],
            ['storage_key' => 'private/path', 'name' => 'after'],
        );

        $record = AuditLog::query()->first();

        $this->assertNotNull($record);
        $this->assertSame('before', $record->before_json['name']);
        $this->assertSame(AuditPayloadSanitizer::REDACTED, $record->before_json['password']);
        $this->assertSame('after', $record->after_json['name']);
        $this->assertSame(AuditPayloadSanitizer::REDACTED, $record->after_json['storage_key']);

        $context->clear();
    }
}
