<?php

namespace App\Contracts;

/**
 * Manages hash-chain integrity for append-only records (audit_logs, activity_events).
 *
 * Each record carries the SHA-256 digest of the previous record in the chain,
 * forming a per-tenant tamper-evident sequence.
 */
interface HashChainService
{
    /**
     * Compute the previous_hash value for a new record in a tenant's chain.
     *
     * @param  string  $table  Either 'audit_logs' or 'activity_events'.
     * @return string|null SHA-256 hex of the last record, or null if this is the first.
     */
    public function previousHash(int $tenantId, string $table): ?string;

    /**
     * Verify the hash chain for all records of a tenant in the given table.
     *
     * @return bool True if every record's previous_hash matches the hash of its predecessor.
     */
    public function verifyChain(int $tenantId, string $table): bool;
}
