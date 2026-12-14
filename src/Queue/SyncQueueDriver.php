<?php

declare(strict_types=1);

namespace SmileCore\Queue;

use Throwable;

/**
 * Runs a job immediately. The default driver for a fresh project: no worker, no table.
 *
 * A failing job is rethrown to the caller, because synchronous work has no retry budget.
 */
final class SyncQueueDriver implements QueueDriver
{
    public function push(Job $job, string $queue, int $delaySeconds, int $maxAttempts, int $retryAfter): string
    {
        $job->handle();

        return 'sync';
    }

    public function reserve(string $queue): ?ReservedJob
    {
        return null;
    }

    public function delete(ReservedJob $job): void
    {
    }

    public function release(ReservedJob $job, int $delaySeconds): void
    {
    }

    public function fail(ReservedJob $job, Throwable $error): void
    {
    }

    public function size(string $queue): int
    {
        return 0;
    }

    public function failed(int $limit = 50): array
    {
        return [];
    }

    public function retryFailed(?int $id = null): int
    {
        return 0;
    }

    public function flushFailed(): int
    {
        return 0;
    }
}
