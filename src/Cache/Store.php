<?php

declare(strict_types=1);

namespace SmileCore\Cache;

/**
 * A cache backend. Keys are already namespaced by {@see Cache}; stores never see raw keys.
 *
 * Values must be scalars, arrays, or serializable objects without resources. A store may
 * drop an entry at any time (expiry), so callers must always be able to recompute it.
 */
interface Store
{
    public function get(string $key, mixed $default = null): mixed;

    public function put(string $key, mixed $value, int $seconds): void;

    public function forget(string $key): bool;

    public function has(string $key): bool;

    public function flush(): void;

    /**
     * Atomically add to an integer entry and return the new value.
     */
    public function increment(string $key, int $amount = 1, int $seconds = 3600): int;

    /**
     * Atomically count a hit in a fixed window that starts at the first hit.
     *
     * Concurrent callers for the same key must never read the same count and write it
     * back; each hit gets its own increment and the window is not extended.
     *
     * @return array{attempts: int, resetAt: int}
     */
    public function incrementWindow(string $key, int $seconds): array;
}
