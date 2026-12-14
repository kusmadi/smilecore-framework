<?php

declare(strict_types=1);

namespace SmileCore\Queue;

use SmileCore\Exception\SmileException;

/**
 * Chooses per-job settings, then hands the job to the configured driver.
 */
final class QueueManager
{
    public function __construct(
        private readonly QueueDriver $driver,
        private readonly string $defaultQueue = 'default',
        private readonly int $maxAttempts = 3,
        private readonly int $retryAfter = 60,
    ) {
    }

    public function push(Job $job, ?string $queue = null, int $delaySeconds = 0): string
    {
        $queue ??= $job instanceof ConfigurableJob ? $job->queueName() : $this->defaultQueue;
        $queue = trim($queue);

        if ($queue === '' || strlen($queue) > 80) {
            throw new SmileException('Nama queue harus 1–80 karakter.');
        }

        $maxAttempts = $job instanceof ConfigurableJob ? $job->maxAttempts() : $this->maxAttempts;
        $retryAfter = $job instanceof ConfigurableJob ? $job->retryAfter() : $this->retryAfter;

        return $this->driver->push($job, $queue, max(0, $delaySeconds), max(1, $maxAttempts), max(0, $retryAfter));
    }

    public function driver(): QueueDriver
    {
        return $this->driver;
    }

    public function size(string $queue = 'default'): int
    {
        return $this->driver->size($queue);
    }

    /**
     * @return list<array{id: int, queue: string, exception: string, failed_at: string}>
     */
    public function failed(int $limit = 50): array
    {
        return $this->driver->failed($limit);
    }

    public function retryFailed(?int $id = null): int
    {
        return $this->driver->retryFailed($id);
    }

    public function flushFailed(): int
    {
        return $this->driver->flushFailed();
    }

    public function defaultQueue(): string
    {
        return $this->defaultQueue;
    }
}
