<?php

declare(strict_types=1);

namespace SmileCore\Cache;

use SmileCore\Exception\ConfigurationException;

/**
 * Filesystem cache for shared hosting (blueprint §35): no daemon or extension required.
 *
 * File names are derived from the hashed key, so a key can never influence the path. Writes
 * go through a temporary file and `rename()`, so a concurrent reader never sees a half-written
 * entry. Entries are structured as `expires-at\nserialized-value`.
 */
final class FileStore implements Store
{
    private const WRITE_FLAGS = LOCK_EX;

    public function __construct(private readonly string $directory)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $file = $this->file($key);

        if (!is_file($file)) {
            return $default;
        }

        $contents = @file_get_contents($file);

        if (!is_string($contents)) {
            return $default;
        }

        $newline = strpos($contents, "\n");

        if ($newline === false) {
            @unlink($file);

            return $default;
        }

        $header = substr($contents, 0, $newline);

        if (preg_match('/^\d+$/', $header) !== 1) {
            @unlink($file);

            return $default;
        }

        $expires = (int) $header;

        if ($expires !== 0 && $expires <= time()) {
            @unlink($file);

            return $default;
        }

        $payload = substr($contents, $newline + 1);
        $value = @unserialize($payload, ['allowed_classes' => false]);

        if ($value === false && $payload !== 'b:0;') {
            @unlink($file);

            return $default;
        }

        return $value;
    }

    public function put(string $key, mixed $value, int $seconds): void
    {
        $this->ensureDirectory();

        $file = $this->file($key);
        $payload = ($seconds > 0 ? time() + $seconds : 0) . "\n" . serialize($value);
        $temporary = $file . '.' . bin2hex(random_bytes(8)) . '.tmp';

        if (@file_put_contents($temporary, $payload, self::WRITE_FLAGS) === false) {
            @unlink($temporary);

            throw new ConfigurationException(sprintf('Cache tidak dapat menulis ke "%s".', $this->directory));
        }

        @chmod($temporary, 0640);

        if (!@rename($temporary, $file)) {
            @unlink($temporary);

            throw new ConfigurationException(sprintf('Cache tidak dapat mengganti entri di "%s".', $this->directory));
        }
    }

    public function forget(string $key): bool
    {
        $file = $this->file($key);

        return is_file($file) && @unlink($file);
    }

    public function has(string $key): bool
    {
        $missing = new \stdClass();

        return $this->get($key, $missing) !== $missing;
    }

    public function flush(): void
    {
        if (!is_dir($this->directory)) {
            return;
        }

        foreach (glob($this->directory . '/*.cache') ?: [] as $file) {
            @unlink($file);
        }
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
        $this->ensureDirectory();
        $handle = @fopen($this->directory . '/.lock', 'c');

        if ($handle === false) {
            throw new ConfigurationException(sprintf('Cache tidak dapat membuka kunci di "%s".', $this->directory));
        }

        try {
            if (!@flock($handle, LOCK_EX)) {
                throw new ConfigurationException(sprintf('Cache tidak dapat mengunci "%s".', $this->directory));
            }

            try {
                $now = time();
                $current = $this->get($key);
                $attempts = 1;
                $resetAt = $now + $seconds;

                if (
                    is_array($current)
                    && is_numeric($current['attempts'] ?? null)
                    && is_numeric($current['reset_at'] ?? null)
                    && (int) $current['reset_at'] > $now
                ) {
                    $attempts = (int) $current['attempts'] + 1;
                    $resetAt = (int) $current['reset_at'];
                }

                $this->put($key, ['attempts' => $attempts, 'reset_at' => $resetAt], max(1, $resetAt - $now));

                return ['attempts' => $attempts, 'resetAt' => $resetAt];
            } finally {
                @flock($handle, LOCK_UN);
            }
        } finally {
            @fclose($handle);
        }
    }

    private function file(string $key): string
    {
        return $this->directory . '/' . hash('sha256', $key) . '.cache';
    }

    private function ensureDirectory(): void
    {
        if (is_dir($this->directory)) {
            return;
        }

        if (!@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new ConfigurationException(sprintf('Direktori cache "%s" tidak dapat dibuat.', $this->directory));
        }
    }
}
