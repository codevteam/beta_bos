<?php

namespace App\Services;

use App\Contracts\HashChainService;
use Illuminate\Database\ConnectionInterface;

class DbHashChainService implements HashChainService
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function previousHash(int $tenantId, string $table): ?string
    {
        $record = $this->db->table($table)
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->first(['id', 'previous_hash']);

        if ($record === null) {
            return null; // First record in the chain.
        }

        // The hash of a record is computed from its own content + previous_hash.
        return $this->computeRecordHash($table, (array) $record);
    }

    public function verifyChain(int $tenantId, string $table): bool
    {
        $records = $this->db->table($table)
            ->where('tenant_id', $tenantId)
            ->orderByAsc('id')
            ->get()
            ->all();

        if (count($records) <= 1) {
            return true;
        }

        for ($i = 1; $i < count($records); $i++) {
            $previousRecord = (array) $records[$i - 1];
            $expectedHash = $this->computeRecordHash($table, $previousRecord);

            $currentRecord = (array) $records[$i];

            if (! hash_equals($expectedHash, $currentRecord['previous_hash'] ?? '')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Compute the SHA-256 digest of a record used in the chain.
     *
     * Only deterministic, immutable fields are included to ensure consistent hashing.
     */
    private function computeRecordHash(string $table, array $record): string
    {
        $data = [
            'table' => $table,
            'id' => $record['id'],
        ];

        // Include tenant_id for tenant-owned tables.
        if (isset($record['tenant_id'])) {
            $data['tenant_id'] = (int) $record['tenant_id'];
        }

        // Include the event/name for context.
        if (isset($record['event'])) {
            $data['event'] = $record['event'];
        } elseif (isset($record['name'])) {
            $data['name'] = $record['name'];
        }

        // Include occurred_at for ordering.
        if (isset($record['occurred_at'])) {
            $data['occurred_at'] = $record['occurred_at'];
        }

        // Chain the previous record's hash if it exists.
        if (! empty($record['previous_hash'])) {
            $data['previous_hash'] = $record['previous_hash'];
        }

        ksort($data);

        return hash('sha256', json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));
    }
}
