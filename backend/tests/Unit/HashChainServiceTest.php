<?php

namespace Tests\Unit;

use App\Services\DbHashChainService;
use Illuminate\Database\ConnectionInterface;
use Mockery;
use PHPUnit\Framework\TestCase;

class HashChainServiceTest extends TestCase
{
    private DbHashChainService $service;

    private ConnectionInterface $db;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = Mockery::mock(ConnectionInterface::class);
        $this->service = new DbHashChainService($this->db);
    }

    public function test_previous_hash_is_null_for_empty_chain(): void
    {
        $this->db->shouldReceive('table->where->orderByDesc->first')
            ->once()
            ->andReturn(null);

        $this->assertNull($this->service->previousHash(1, 'audit_logs'));
    }

    public function test_verify_chain_returns_true_for_single_record(): void
    {
        $this->db->shouldReceive('table->where->orderByAsc->get->all')
            ->once()
            ->andReturn([0]); // At least one element

        // DB::raw is used inside computeRecordHash — mock not needed for empty chain.
        $this->assertTrue($this->service->verifyChain(1, 'audit_logs'));
    }

    public function test_verify_chain_detects_tampering(): void
    {
        $record1 = (object) [
            'id' => 1,
            'tenant_id' => 10,
            'event' => 'user.login',
            'occurred_at' => '2026-08-03 10:00:00',
            'previous_hash' => null,
        ];

        $record2 = (object) [
            'id' => 2,
            'tenant_id' => 10,
            'event' => 'user.logout',
            'occurred_at' => '2026-08-03 11:00:00',
            'previous_hash' => 'tampered_value', // Intentionally wrong
        ];

        $this->db->shouldReceive('table->where->orderByAsc->get->all')
            ->once()
            ->andReturn([$record1, $record2]);

        $this->assertFalse($this->service->verifyChain(10, 'audit_logs'));
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
