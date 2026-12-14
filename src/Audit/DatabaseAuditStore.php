<?php

declare(strict_types=1);

namespace SmileCore\Audit;

use SmileCore\Database\Connection\Connection;
use SmileCore\Exception\ConfigurationException;

/**
 * Database audit table. Schema (see docs/security.md):
 *
 *   audit_logs(id, actor, action, resource, result, ip, metadata, created_at)
 */
final class DatabaseAuditStore implements AuditStore
{
    private readonly string $table;

    public function __construct(
        private readonly Connection $connection,
        string $table = 'audit_logs',
    ) {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) !== 1) {
            throw new ConfigurationException(sprintf('Nama tabel audit "%s" tidak valid.', $table));
        }

        $this->table = $table;
    }

    /**
     * @param array<string, mixed> $entry
     */
    public function write(array $entry): void
    {
        $metadata = json_encode($entry['metadata'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $this->connection->table($this->table)->insert([
            'actor' => $entry['actor'] ?? null,
            'action' => $entry['action'] ?? 'unknown',
            'resource' => $entry['resource'] ?? null,
            'result' => $entry['result'] ?? 'failure',
            'ip' => $entry['ip'] ?? null,
            'metadata' => is_string($metadata) ? $metadata : '{}',
            'created_at' => $entry['created_at'] ?? gmdate('Y-m-d H:i:s'),
        ]);
    }
}
