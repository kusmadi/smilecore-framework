<?php

declare(strict_types=1);

namespace SmileCore\Cache;

use InvalidArgumentException;

/**
 * Small, explicit cache API over a {@see Store} (blueprint §35).
 *
 * Keys are namespaced and hashed before they reach a driver, so any string is a valid key
 * and no key can escape a storage directory.
 */
final class Cache
{
    public function __construct(
        private readonly Store $store,
        private readonly string $prefix = 'smile',
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->store->get($this->id($key), $default);
    }

    public function put(string $key, mixed $value, int $seconds = 3600): void
    {
        $this->store->put($this->id($key), $value, $seconds);
    }

    /**
     * Store a value with no expiry.
     */
    public function forever(string $key, mixed $value): void
    {
        $this->store->put($this->id($key), $value, 0);
    }

    /**
     * Return the cached value or compute, store, and return it.
     */
    public function remember(string $key, int $seconds, callable $callback): mixed
    {
        $missing = new \stdClass();
        $cached = $this->store->get($this->id($key), $missing);

        if ($cached !== $missing) {
            return $cached;
        }

        $value = $callback();

        $this->put($key, $value, $seconds);

        return $value;
    }

    public function rememberForever(string $key, callable $callback): mixed
    {
        $missing = new \stdClass();
        $cached = $this->store->get($this->id($key), $missing);

        if ($cached !== $missing) {
            return $cached;
        }

        $value = $callback();

        $this->forever($key, $value);

        return $value;
    }

    public function has(string $key): bool
    {
        return $this->store->has($this->id($key));
    }

    public function forget(string $key): bool
    {
        return $this->store->forget($this->id($key));
    }

    public function flush(): void
    {
        $this->store->flush();
    }

    public function increment(string $key, int $amount = 1, int $seconds = 3600): int
    {
        return $this->store->increment($this->id($key), $amount, $seconds);
    }

    /**
     * @return array{attempts: int, resetAt: int}
     */
    public function incrementWindow(string $key, int $seconds): array
    {
        return $this->store->incrementWindow($this->id($key), $seconds);
    }

    public function store(): Store
    {
        return $this->store;
    }

    private function id(string $key): string
    {
        if ($key === '') {
            throw new InvalidArgumentException('Cache key tidak boleh kosong.');
        }

        return $this->prefix . ':' . hash('sha256', $key);
    }
}
