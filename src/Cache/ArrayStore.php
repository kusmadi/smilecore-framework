<?php

declare(strict_types=1);

namespace SmileCore\Cache;

/**
 * In-request cache. Used by tests and by `cache.default=array`; nothing survives the request.
 */
final class ArrayStore implements Store
{
    /**
     * @var array<string, array{expires: int, value: mixed}>
     */
    private array $items = [];

    public function get(string $key, mixed $default = null): mixed
    {
        if (!array_key_exists($key, $this->items)) {
            return $default;
        }

        $item = $this->items[$key];

        if ($item['expires'] !== 0 && $item['expires'] <= time()) {
            unset($this->items[$key]);

            return $default;
        }

        return $item['value'];
    }

    public function put(string $key, mixed $value, int $seconds): void
    {
        $this->items[$key] = [
            'expires' => $seconds > 0 ? time() + $seconds : 0,
            'value' => $value,
        ];
    }

    public function forget(string $key): bool
    {
        $existed = array_key_exists($key, $this->items);
        unset($this->items[$key]);

        return $existed;
    }

    public function has(string $key): bool
    {
        return $this->get($key, self::missing()) !== self::missing();
    }

    public function flush(): void
    {
        $this->items = [];
    }

    public function increment(string $key, int $amount = 1, int $seconds = 3600): int
    {
        $current = $this->get($key, 0);
        $next = (is_int($current) ? $current : (int) (is_numeric($current) ? $current : 0)) + $amount;

        $this->put($key, $next, $seconds);

        return $next;
    }

    /**
     * @return array{attempts: int, resetAt: int}
     */
    public function incrementWindow(string $key, int $seconds): array
    {
        $seconds = max(1, $seconds);
        $now = time();
        $current = $this->get($key);
        $attempts = 1;
        $resetAt = $now + $seconds;

        if (
            is_array($current)
            && is_numeric($current['attempts'] ?? null)
            && is_numeric($current['reset_at'] ?? null)
            && (int) $current['reset_at'] > $now
        ) {
            $attempts = (int) $current['attempts'] + 1;
            $resetAt = (int) $current['reset_at'];
        }

        $this->put($key, ['attempts' => $attempts, 'reset_at' => $resetAt], max(1, $resetAt - $now));

        return ['attempts' => $attempts, 'resetAt' => $resetAt];
    }

    /**
     * Unique sentinel, so a cached `null` is distinguishable from a miss.
     */
    private static function missing(): object
    {
        static $sentinel = null;

        return $sentinel ??= new \stdClass();
    }
}
