<?php

declare(strict_types=1);

namespace SmileCore\Cache;

use SmileCore\Database\Connection\Connection;
use SmileCore\Exception\ConfigurationException;

/**
 * Database cache (blueprint §35), for hosts without a writable cache directory.
 *
 * Requires a table with `key` (primary, varchar 191), `value` (text) and `expires_at`
 * (bigint null, unix timestamp). The schema is documented in docs/security.md.
 */
final class DatabaseStore implements Store
{
    private readonly string $table;

    public function __construct(
        private readonly Connection $connection,
        string $table = 'cache',
    ) {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) !== 1) {
            throw new ConfigurationException(sprintf('Nama tabel cache "%s" tidak valid.', $table));
        }

        $this->table = $table;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $row = $this->connection->table($this->table)->where('key', $key)->first();

        if ($row === null) {
            return $default;
        }

        $expires = $row['expires_at'] ?? null;

        if ($expires !== null && (int) $expires <= time()) {
            $this->connection->table($this->table)->where('key', $key)->delete();

            return $default;
        }

        $payload = $row['value'] ?? null;

        if (!is_string($payload)) {
            return $default;
        }

        $value = @unserialize($payload, ['allowed_classes' => false]);

        return $value === false && $payload !== 'b:0;' ? $default : $value;
    }

    public function put(string $key, mixed $value, int $seconds): void
    {
        $record = [
            'key' => $key,
            'value' => serialize($value),
            'expires_at' => $seconds > 0 ? time() + $seconds : null,
        ];

        $exists = $this->connection->table($this->table)->where('key', $key)->exists();

        if ($exists) {
            $this->connection->table($this->table)->where('key', $key)->update($record);

            return;
        }

        $this->connection->table($this->table)->insert($record);
    }

    public function forget(string $key): bool
    {
        return $this->connection->table($this->table)->where('key', $key)->delete() > 0;
    }

    public function has(string $key): bool
    {
        $missing = new \stdClass();

        return $this->get($key, $missing) !== $missing;
    }

    public function flush(): void
    {
        $this->connection->table($this->table)->truncate();
    }

    public function increment(string $key, int $amount = 1, int $seconds = 3600): int
    {
        $current = $this->get($key, 0);
        $next = (is_int($current) ? $current : (int) (is_numeric($current) ? $current : 0)) + $amount;

        $this->put($key, $next, $seconds);

        return $next;
    }

    /**
     * @return array{attempts: int, resetAt: int}
     */
    public function incrementWindow(string $key, int $seconds): array
    {
        $seconds = max(1, $seconds);

        return $this->connection->transaction(function (Connection $connection) use ($key, $seconds): array {
            $now = time();
            $resetAt = $now + $seconds;
            $attempts = 1;

            // INSERT IGNORE + SELECT ... FOR UPDATE membuat baris (bila belum ada) lalu
            // menguncinya, sehingga dua request bersamaan tidak membaca hitungan yang sama.
            $connection->statement(
                'INSERT IGNORE INTO `' . $this->table . '` (`key`, `value`, `expires_at`) VALUES (?, ?, ?)',
                [$key, serialize(null), $resetAt],
            );
            $row = $connection->selectOne(
                'SELECT `value`, `expires_at` FROM `' . $this->table . '` WHERE `key` = ? FOR UPDATE',
                [$key],
            );

            if (is_array($row)) {
                $expires = $row['expires_at'] ?? null;
                $current = is_string($row['value'] ?? null)
                    ? @unserialize($row['value'], ['allowed_classes' => false])
                    : null;

                if (
                    ($expires === null || (int) $expires > $now)
                    && is_array($current)
                    && is_numeric($current['attempts'] ?? null)
                    && is_numeric($current['reset_at'] ?? null)
                    && (int) $current['reset_at'] > $now
                ) {
                    $attempts = (int) $current['attempts'] + 1;
                    $resetAt = (int) $current['reset_at'];
                }
            }

            $connection->statement(
                'UPDATE `' . $this->table . '` SET `value` = ?, `expires_at` = ? WHERE `key` = ?',
                [serialize(['attempts' => $attempts, 'reset_at' => $resetAt]), $resetAt, $key],
            );

            return ['attempts' => $attempts, 'resetAt' => $resetAt];
        });
    }
}
