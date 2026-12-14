<?php

declare(strict_types=1);

namespace SmileCore\Queue;

use Throwable;

/**
 * In-memory queue for tests and single-process scripts. Nothing survives the request.
 *
 * @phpstan-type Row array{id: int, queue: string, payload: string, available_at: int, reserved_at: int|null, attempts: int, max_attempts: int, retry_after: int}
 */
final class ArrayQueueDriver implements QueueDriver
{
    /**
     * @var list<array{id: int, queue: string, payload: string, available_at: int, reserved_at: int|null, attempts: int, max_attempts: int, retry_after: int}>
     */
    private array $jobs = [];

    /**
     * @var list<array{id: int, queue: string, payload: string, exception: string, failed_at: int}>
     */
    private array $failed = [];

    private int $nextId = 1;

    private int $nextFailedId = 1;

    public function __construct(private readonly int $staleAfter = 300)
    {
    }

    public function push(Job $job, string $queue, int $delaySeconds, int $maxAttempts, int $retryAfter): string
    {
        $id = (string) $this->nextId++;

        $this->jobs[] = [
            'id' => (int) $id,
            'queue' => $queue,
            'payload' => QueuePayload::encode($job),
            'available_at' => time() + max(0, $delaySeconds),
            'reserved_at' => null,
            'attempts' => 0,
            'max_attempts' => max(1, $maxAttempts),
            'retry_after' => max(0, $retryAfter),
        ];

        return $id;
    }

    public function reserve(string $queue): ?ReservedJob
    {
        $now = time();

        foreach ($this->jobs as $index => $row) {
            $reservedRecently = $row['reserved_at'] !== null && $row['reserved_at'] > $now - max(1, $this->staleAfter);

            if ($row['queue'] !== $queue || $row['available_at'] > $now || $reservedRecently) {
                continue;
            }

            $this->jobs[$index]['reserved_at'] = $now;
            $this->jobs[$index]['attempts'] = $row['attempts'] + 1;

            return new ReservedJob(
                (string) $row['id'],
                $row['queue'],
                $row['payload'],
                $row['attempts'] + 1,
                $row['max_attempts'],
                $row['retry_after'],
            );
        }

        return null;
    }

    public function delete(ReservedJob $job): void
    {
        $this->jobs = array_values(array_filter(
            $this->jobs,
            static fn (array $row): bool => $row['id'] !== (int) $job->id,
        ));
    }

    public function release(ReservedJob $job, int $delaySeconds): void
    {
        foreach ($this->jobs as $index => $row) {
            if ($row['id'] !== (int) $job->id) {
                continue;
            }

            $this->jobs[$index]['reserved_at'] = null;
            $this->jobs[$index]['available_at'] = time() + max(0, $delaySeconds);

            return;
        }
    }

    public function fail(ReservedJob $job, Throwable $error): void
    {
        $this->failed[] = [
            'id' => $this->nextFailedId++,
            'queue' => $job->queue,
            'payload' => $job->payload,
            'exception' => $error->getMessage(),
            'failed_at' => time(),
        ];

        $this->delete($job);
    }

    public function size(string $queue): int
    {
        return count(array_filter(
            $this->jobs,
            static fn (array $row): bool => $row['queue'] === $queue,
        ));
    }

    public function failed(int $limit = 50): array
    {
        $rows = [];

        foreach (array_slice(array_reverse($this->failed), 0, max(1, $limit)) as $row) {
            $rows[] = [
                'id' => $row['id'],
                'queue' => $row['queue'],
                'exception' => $row['exception'],
                'failed_at' => gmdate('Y-m-d H:i:s', $row['failed_at']),
            ];
        }

        return $rows;
    }

    public function retryFailed(?int $id = null): int
    {
        $retried = 0;
        $remaining = [];

        foreach ($this->failed as $row) {
            if ($id !== null && $row['id'] !== $id) {
                $remaining[] = $row;

                continue;
            }

            $this->jobs[] = [
                'id' => $this->nextId++,
                'queue' => $row['queue'],
                'payload' => $row['payload'],
                'available_at' => time(),
                'reserved_at' => null,
                'attempts' => 0,
                'max_attempts' => 3,
                'retry_after' => 60,
            ];

            $retried++;
        }

        $this->failed = $remaining;

        return $retried;
    }

    public function flushFailed(): int
    {
        $count = count($this->failed);
        $this->failed = [];

        return $count;
    }
}
