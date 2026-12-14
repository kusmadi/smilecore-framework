<?php

declare(strict_types=1);

namespace SmileCore\Queue;

/**
 * Convenience base class with the documented queue defaults.
 *
 * Extend it when a job needs retries or a dedicated queue; implementing
 * {@see ConfigurableJob} directly also works.
 */
abstract class QueueableJob implements ConfigurableJob
{
    public function queueName(): string
    {
        return 'default';
    }

    public function maxAttempts(): int
    {
        return 3;
    }

    public function retryAfter(): int
    {
        return 60;
    }
}
