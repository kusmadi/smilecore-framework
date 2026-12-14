<?php

declare(strict_types=1);

namespace SmileCore\Queue;

use SmileCore\Exception\SmileException;

/**
 * Static entry point for `Queue::push(new SendWelcomeEmail(...))`.
 *
 * Installed by {@see QueueServiceProvider}; tests may swap the manager and call `forget()`.
 */
final class Queue
{
    private static ?QueueManager $manager = null;

    public static function useManager(?QueueManager $manager): void
    {
        self::$manager = $manager;
    }

    public static function manager(): QueueManager
    {
        if (!self::$manager instanceof QueueManager) {
            throw new SmileException('Queue belum dikonfigurasi. Daftarkan QueueServiceProvider lebih dulu.');
        }

        return self::$manager;
    }

    public static function push(Job $job, ?string $queue = null, int $delaySeconds = 0): string
    {
        return self::manager()->push($job, $queue, $delaySeconds);
    }

    public static function forget(): void
    {
        self::$manager = null;
    }
}
