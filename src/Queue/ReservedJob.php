<?php

declare(strict_types=1);

namespace SmileCore\Queue;

use SmileCore\Exception\SmileException;

/**
 * A job that a driver has reserved for this worker.
 *
 * `$attempts` already includes the current run, so a job with `maxAttempts = 3` fails after
 * the third unsuccessful attempt.
 */
final class ReservedJob
{
    public function __construct(
        public readonly string $id,
        public readonly string $queue,
        public readonly string $payload,
        public readonly int $attempts,
        public readonly int $maxAttempts,
        public readonly int $retryAfter,
    ) {
    }

    /**
     * @throws SmileException when the payload is corrupt or holds a non-Job value.
     */
    public function job(): Job
    {
        $decoded = base64_decode($this->payload, true);
        $job = $decoded === false ? false : @unserialize($decoded, ['allowed_classes' => true]);

        if (!$job instanceof Job) {
            throw new SmileException(sprintf('Payload queue "%s" tidak berisi objek %s.', $this->id, Job::class));
        }

        return $job;
    }

    public function shouldFail(): bool
    {
        return $this->attempts >= max(1, $this->maxAttempts);
    }
}
