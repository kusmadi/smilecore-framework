<?php

declare(strict_types=1);

namespace SmileCore\Audit;

/**
 * Destination for audit entries (blueprint §38). Entries are already redacted and serialized
 * by {@see AuditLogger}; a store only has to persist them.
 */
interface AuditStore
{
    /**
     * @param array<string, mixed> $entry
     */
    public function write(array $entry): void;
}
