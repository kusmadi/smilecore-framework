<?php

declare(strict_types=1);

namespace SmileCore\Audit;

use SmileCore\Exception\ConfigurationException;

/**
 * Append-only JSON-lines audit log at 0600. Default driver because it works on every shared
 * hosting plan without a database table.
 */
final class FileAuditStore implements AuditStore
{
    public function __construct(private readonly string $path)
    {
    }

    /**
     * @param array<string, mixed> $entry
     */
    public function write(array $entry): void
    {
        $json = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (!is_string($json)) {
            throw new ConfigurationException('Entri audit tidak dapat di-encode sebagai JSON.');
        }

        $directory = dirname($this->path);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new ConfigurationException(sprintf('Direktori audit "%s" tidak dapat dibuat.', $directory));
        }

        if (@file_put_contents($this->path, $json . "\n", FILE_APPEND | LOCK_EX) === false) {
            throw new ConfigurationException(sprintf('Audit log "%s" tidak dapat ditulis.', $this->path));
        }

        @chmod($this->path, 0600);
    }
}
