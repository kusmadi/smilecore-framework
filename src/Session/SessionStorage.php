<?php

declare(strict_types=1);

namespace SmileCore\Session;

/**
 * Persistence for session payloads. Drivers: file (default shared hosting), array (tests).
 */
interface SessionStorage
{
    /**
     * @return array<string, mixed>|null null when the session does not exist or has expired
     */
    public function read(string $id): ?array;

    /**
     * @param array<string, mixed> $data
     */
    public function write(string $id, array $data, int $expiresAt): void;

    public function delete(string $id): void;
}
