<?php

declare(strict_types=1);

namespace SmileCore\Session;

/**
 * In-memory session storage for tests.
 */
final class ArraySessionStorage implements SessionStorage
{
    /**
     * @var array<string, array{expires_at: int, data: array<string, mixed>}>
     */
    private array $sessions = [];

    public function read(string $id): ?array
    {
        $entry = $this->sessions[$id] ?? null;

        if ($entry === null) {
            return null;
        }

        if ($entry['expires_at'] <= time()) {
            unset($this->sessions[$id]);

            return null;
        }

        return $entry['data'];
    }

    public function write(string $id, array $data, int $expiresAt): void
    {
        $this->sessions[$id] = ['expires_at' => $expiresAt, 'data' => $data];
    }

    public function delete(string $id): void
    {
        unset($this->sessions[$id]);
    }

    public function count(): int
    {
        return count($this->sessions);
    }
}
