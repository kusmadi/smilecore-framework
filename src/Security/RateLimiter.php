<?php

declare(strict_types=1);

namespace SmileCore\Security;

use SmileCore\Cache\Cache;

/**
 * Fixed-window rate limiter backed by the cache engine (blueprint §30 no. 8).
 *
 * The window starts at the first hit and never slides, so a client cannot extend its budget
 * by waiting a little between requests. `availableIn()` reports when the window resets.
 */
final class RateLimiter
{
    public function __construct(
        private readonly Cache $cache,
        private readonly string $prefix = 'rate',
    ) {
    }

    /**
     * Count one attempt and return the number of attempts in the current window.
     */
    public function hit(string $key, int $decaySeconds): int
    {
        $decaySeconds = max(1, $decaySeconds);
        $timerKey = $this->timerKey($key);
        $timer = $this->cache->get($timerKey);

        if (!is_int($timer) || $timer <= time()) {
            $this->cache->put($timerKey, time() + $decaySeconds, $decaySeconds);
            $timer = time() + $decaySeconds;
            $attempts = 1;
        } else {
            $attempts = $this->cache->get($this->countKey($key), 0);
            $attempts = (is_int($attempts) ? $attempts : (int) (is_numeric($attempts) ? $attempts : 0)) + 1;
        }

        $ttl = max(1, $timer - time());
        $this->cache->put($this->countKey($key), $attempts, $ttl);

        return $attempts;
    }

    public function attempts(string $key): int
    {
        $attempts = $this->cache->get($this->countKey($key), 0);

        return is_int($attempts) ? $attempts : (int) (is_numeric($attempts) ? $attempts : 0);
    }

    public function tooManyAttempts(string $key, int $maxAttempts): bool
    {
        return $this->attempts($key) >= max(1, $maxAttempts) && $this->availableIn($key) > 0;
    }

    /**
     * Seconds until the window resets; 0 means no active window.
     */
    public function availableIn(string $key): int
    {
        $timer = $this->cache->get($this->timerKey($key));

        if (!is_int($timer)) {
            return 0;
        }

        return max(0, $timer - time());
    }

    public function clear(string $key): void
    {
        $this->cache->forget($this->countKey($key));
        $this->cache->forget($this->timerKey($key));
    }

    private function countKey(string $key): string
    {
        return $this->prefix . ':' . $key . ':count';
    }

    private function timerKey(string $key): string
    {
        return $this->prefix . ':' . $key . ':timer';
    }
}
