<?php

declare(strict_types=1);

namespace SmileCore\Queue;

/**
 * Optional per-job queue settings. Jobs that do not implement it use the defaults from
 * `config/queue.php` (3 attempts, 60 second retry delay, queue `default`).
 */
interface ConfigurableJob extends Job
{
    public function queueName(): string;

    public function maxAttempts(): int;

    public function retryAfter(): int;
}
