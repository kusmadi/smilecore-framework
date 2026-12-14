<?php

declare(strict_types=1);

namespace SmileCore\Event;

use SmileCore\Exception\SmileException;

/**
 * Static entry point for `Event::dispatch(...)` from the blueprint (§33).
 *
 * The dispatcher is installed by {@see EventServiceProvider}. Code that needs isolation can
 * call `Event::forget()`; tests do this so static state never leaks between cases.
 */
final class Event
{
    private static ?EventDispatcher $dispatcher = null;

    public static function useDispatcher(?EventDispatcher $dispatcher): void
    {
        self::$dispatcher = $dispatcher;
    }

    public static function dispatcher(): EventDispatcher
    {
        if (!self::$dispatcher instanceof EventDispatcher) {
            throw new SmileException('Event dispatcher belum dikonfigurasi. Daftarkan EventServiceProvider lebih dulu.');
        }

        return self::$dispatcher;
    }

    public static function listen(string $event, mixed $listener): void
    {
        self::dispatcher()->listen($event, $listener);
    }

    public static function dispatch(object $event): object
    {
        return self::dispatcher()->dispatch($event);
    }

    public static function forget(): void
    {
        self::$dispatcher = null;
    }
}
