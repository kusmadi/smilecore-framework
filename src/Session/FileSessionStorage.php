<?php

declare(strict_types=1);

namespace SmileCore\Session;

use SmileCore\Exception\SmileException;

/**
 * File-based session storage: one JSON file per session in storage/framework/sessions.
 *
 * Writes are atomic (temp file + rename) so a concurrent request never reads a half-written
 * file. Session ids are validated before touching the filesystem to rule out traversal.
 */
final class FileSessionStorage implements SessionStorage
{
    public function __construct(private readonly string $directory)
    {
    }

    public function read(string $id): ?array
    {
        $file = $this->path($id);

        if (!is_file($file)) {
            return null;
        }

        $contents = @file_get_contents($file);

        if ($contents === false) {
            return null;
        }

        /** @var mixed $decoded */
        $decoded = json_decode($contents, true);

        if (!is_array($decoded) || !isset($decoded['expires_at'], $decoded['data']) || !is_array($decoded['data'])) {
            return null;
        }

        if ((int) $decoded['expires_at'] <= time()) {
            $this->delete($id);

            return null;
        }

        /** @var array<string, mixed> $data */
        $data = $decoded['data'];

        return $data;
    }

    public function write(string $id, array $data, int $expiresAt): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new SmileException(sprintf('Direktori session tidak dapat dibuat: %s', $this->directory));
        }

        $payload = json_encode(
            ['expires_at' => $expiresAt, 'data' => $data],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        $file = $this->path($id);
        $temporary = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (file_put_contents($temporary, $payload) === false) {
            throw new SmileException(sprintf('Session tidak dapat ditulis: %s', $file));
        }

        chmod($temporary, 0600);

        if (!rename($temporary, $file)) {
            @unlink($temporary);

            throw new SmileException(sprintf('Session tidak dapat disimpan: %s', $file));
        }
    }

    public function delete(string $id): void
    {
        @unlink($this->path($id));
    }

    /**
     * Removes expired session files. Returns the number of files deleted.
     */
    public function gc(int $now = 0): int
    {
        $now = $now > 0 ? $now : time();
        $deleted = 0;

        foreach (glob($this->directory . '/*.session') ?: [] as $file) {
            $contents = @file_get_contents($file);

            if ($contents === false) {
                continue;
            }

            /** @var mixed $decoded */
            $decoded = json_decode($contents, true);

            if (!is_array($decoded) || (int) ($decoded['expires_at'] ?? 0) <= $now) {
                @unlink($file);
                $deleted++;
            }
        }

        return $deleted;
    }

    private function path(string $id): string
    {
        if (preg_match('/^[a-f0-9]{40}$/', $id) !== 1) {
            throw new SmileException('Format session id tidak valid.');
        }

        return rtrim($this->directory, '/') . '/' . $id . '.session';
    }
}
