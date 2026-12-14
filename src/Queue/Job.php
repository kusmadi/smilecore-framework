<?php

declare(strict_types=1);

namespace SmileCore\Queue;

/**
 * Work that can be queued (blueprint §34).
 *
 * A job is a plain class with a `handle()` method; the queue stores only serializable state,
 * so keep models and scalars in properties and resolve services inside `handle()`.
 */
interface Job
{
    public function handle(): void;
}
