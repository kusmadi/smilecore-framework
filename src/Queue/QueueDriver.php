<?php

declare(strict_types=1);

namespace SmileCore\Queue;

use Throwable;

/**
 * Storage backend for jobs. `sync` runs jobs immediately, `database` persists them so a
 * cron entry can process them on shared hosting (blueprint §34).
 */
interface QueueDriver
{
    public function push(Job $job, string $queue, int $delaySeconds, int $maxAttempts, int $retryAfter): string;

    public function reserve(string $queue): ?ReservedJob;

    public function delete(ReservedJob $job): void;

    public function release(ReservedJob $job, int $delaySeconds): void;

    public function fail(ReservedJob $job, Throwable $error): void;

    public function size(string $queue): int;

    /**
     * @return list<array{id: int, queue: string, exception: string, failed_at: string}>
     */
    public function failed(int $limit = 50): array;

    /**
     * Requeues one failed job, or every failed job when `$id` is null. Returns the count.
     */
    public function retryFailed(?int $id = null): int;

    public function flushFailed(): int;
}
