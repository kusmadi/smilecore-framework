<?php

declare(strict_types=1);

namespace SmileCore\Security;

use SmileCore\Cache\Cache;

/**
 * Fixed-window rate limiter backed by the cache engine (blueprint §30 no. 8).
 *
 * The window starts at the first hit and never slides, so a client cannot extend its budget
 * by waiting a little between requests. `availableIn()` reports when the window resets.
 *
 * Counting and checking share one atomic cache operation
 * ({@see \SmileCore\Cache\Store::incrementWindow()}), so two concurrent requests cannot both
 * read the same count and slip past the limit.
 */
final class RateLimiter
{
    public function __construct(
        private readonly Cache $cache,
        private readonly string $prefix = 'rate',
    ) {
    }

    /**
     * Atomically count one attempt and decide whether it is within the limit.
     *
     * @return array{allowed: bool, attempts: int, retryAfter: int}
     */
    public function attempt(string $key, int $maxAttempts, int $decaySeconds): array
    {
        $maxAttempts = max(1, $maxAttempts);
        $state = $this->cache->incrementWindow($this->windowKey($key), max(1, $decaySeconds));
        $retryAfter = max(0, $state['resetAt'] - time());

        return [
            'allowed' => $state['attempts'] <= $maxAttempts,
            'attempts' => $state['attempts'],
            'retryAfter' => $retryAfter,
        ];
    }

    /**
     * Count one attempt and return the number of attempts in the current window.
     */
    public function hit(string $key, int $decaySeconds): int
    {
        return $this->cache->incrementWindow($this->windowKey($key), max(1, $decaySeconds))['attempts'];
    }

    public function attempts(string $key): int
    {
        return $this->state($key)['attempts'] ?? 0;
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
        $state = $this->state($key);

        return $state === null ? 0 : max(0, $state['resetAt'] - time());
    }

    public function clear(string $key): void
    {
        $this->cache->forget($this->windowKey($key));
    }

    /**
     * @return array{attempts: int, resetAt: int}|null
     */
    private function state(string $key): ?array
    {
        $value = $this->cache->get($this->windowKey($key));

        if (
            !is_array($value)
            || !is_numeric($value['attempts'] ?? null)
            || !is_numeric($value['reset_at'] ?? null)
            || (int) $value['reset_at'] <= time()
        ) {
            return null;
        }

        return [
            'attempts' => (int) $value['attempts'],
            'resetAt' => (int) $value['reset_at'],
        ];
    }

    private function windowKey(string $key): string
    {
        return $this->prefix . ':' . $key . ':window';
    }
}
