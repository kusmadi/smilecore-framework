<?php

declare(strict_types=1);

namespace SmileCore\Queue;

/**
 * Counts produced by one worker run, for CLI output and tests.
 */
final class WorkSummary
{
    public function __construct(
        public readonly int $processed = 0,
        public readonly int $failed = 0,
        public readonly int $released = 0,
        public readonly bool $emptiedQueue = false,
    ) {
    }

    public function total(): int
    {
        return $this->processed + $this->failed + $this->released;
    }
}
