<?php

declare(strict_types=1);

namespace SmileCore\Queue;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Processes reserved jobs one at a time (blueprint §34).
 *
 * `drain()` is what `smile queue:work` calls; it is deliberately bounded so a cron run
 * always exits. There is no long-lived daemon requirement.
 */
final class Worker
{
    private const PROCESSED = 'processed';

    private const FAILED = 'failed';

    private const RELEASED = 'released';

    public function __construct(
        private readonly QueueManager $queue,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function runOnce(string $queue): WorkSummary
    {
        return $this->drain($queue, 1, true);
    }

    public function drain(string $queue, int $maxJobs = 100, bool $stopWhenEmpty = true, int $sleepMilliseconds = 250): WorkSummary
    {
        $maxJobs = max(1, $maxJobs);
        $processed = 0;
        $failed = 0;
        $released = 0;
        $emptied = false;

        for ($iteration = 0; $iteration < $maxJobs; $iteration++) {
            $reserved = $this->queue->driver()->reserve($queue);

            if (!$reserved instanceof ReservedJob) {
                $emptied = true;

                if ($stopWhenEmpty) {
                    break;
                }

                usleep(max(0, $sleepMilliseconds) * 1000);

                continue;
            }

            $outcome = $this->process($reserved);

            if ($outcome === self::PROCESSED) {
                $processed++;
            } elseif ($outcome === self::FAILED) {
                $failed++;
            } else {
                $released++;
            }
        }

        return new WorkSummary($processed, $failed, $released, $emptied);
    }

    private function process(ReservedJob $reserved): string
    {
        try {
            $job = $reserved->job();
        } catch (Throwable $exception) {
            $this->report($exception, $reserved);
            $this->queue->driver()->fail($reserved, $exception);

            return self::FAILED;
        }

        try {
            $job->handle();
            $this->queue->driver()->delete($reserved);

            return self::PROCESSED;
        } catch (Throwable $exception) {
            $this->report($exception, $reserved);

            if ($reserved->shouldFail()) {
                $this->queue->driver()->fail($reserved, $exception);

                return self::FAILED;
            }

            $this->queue->driver()->release($reserved, $reserved->retryAfter);

            return self::RELEASED;
        }
    }

    private function report(Throwable $exception, ReservedJob $reserved): void
    {
        $this->logger?->error('Queue job gagal: id {id} (percobaan {attempts}/{max})', [
            'id' => $reserved->id,
            'attempts' => $reserved->attempts,
            'max' => $reserved->maxAttempts,
            'queue' => $reserved->queue,
            'exception' => $exception,
        ]);
    }
}
