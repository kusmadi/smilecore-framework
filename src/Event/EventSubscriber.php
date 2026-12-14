<?php

declare(strict_types=1);

namespace SmileCore\Event;

/**
 * A class that registers several listeners at once (blueprint §33).
 *
 * Subscribers are resolved through the container, so a subscriber may receive constructor
 * dependencies like any other service.
 */
interface EventSubscriber
{
    public function subscribe(EventDispatcher $dispatcher): void;
}
