<?php

declare(strict_types=1);

namespace SmileCore\Cache;

use SmileCore\Database\Connection\Connection;
use SmileCore\Exception\ConfigurationException;

/**
 * Builds the configured cache driver. A fresh Cache instance is returned per call so that a
 * long-running CLI process can switch stores (e.g. for tests) without global state.
 */
final class CacheManager
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        private readonly string $basePath,
        private readonly ?Connection $database = null,
    ) {
    }

    public function cache(?string $name = null): Cache
    {
        $name ??= $this->defaultStore();
        /** @var array<string, mixed> $stores */
        $stores = is_array($this->config['stores'] ?? null) ? $this->config['stores'] : [];
        $store = $stores[$name] ?? null;

        if (!is_array($store)) {
            throw new ConfigurationException(sprintf('Cache store "%s" tidak terdefinisi di config/cache.php.', $name));
        }

        $prefix = $this->config['prefix'] ?? 'smile';

        return new Cache($this->build($name, $store), is_string($prefix) && $prefix !== '' ? $prefix : 'smile');
    }

    public function defaultStore(): string
    {
        $default = $this->config['default'] ?? 'file';

        return is_string($default) && $default !== '' ? $default : 'file';
    }

    /**
     * @param array<string, mixed> $config
     */
    private function build(string $name, array $config): Store
    {
        $driver = $config['driver'] ?? $name;

        return match ($driver) {
            'array' => new ArrayStore(),
            'file' => new FileStore($this->directory($config)),
            'database' => new DatabaseStore($this->connection(), $this->table($config)),
            'redis' => new RedisStore($this->redisConfig($config)),
            default => throw new ConfigurationException(sprintf(
                'Driver cache "%s" tidak dikenal. Gunakan array, file, database, atau redis.',
                is_scalar($driver) ? (string) $driver : get_debug_type($driver),
            )),
        };
    }

    /**
     * @param array<string, mixed> $config
     */
    private function directory(array $config): string
    {
        $path = $config['path'] ?? 'storage/framework/cache/data';

        if (!is_string($path) || $path === '' || str_contains($path, '..')) {
            throw new ConfigurationException('cache.stores.*.path harus path relatif di dalam proyek.');
        }

        return str_starts_with($path, '/')
            ? rtrim($path, '/')
            : rtrim($this->basePath, '/') . '/' . trim($path, '/');
    }

    /**
     * @param array<string, mixed> $config
     */
    /**
     * Prefix Redis mengikuti prefix cache agar `flush()` tidak menghapus key aplikasi lain.
     *
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function redisConfig(array $config): array
    {
        $prefix = $this->config['prefix'] ?? 'smile';
        $config['prefix'] = is_string($prefix) && $prefix !== '' ? $prefix : 'smile';

        return $config;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function table(array $config): string
    {
        $table = $config['table'] ?? 'cache';

        return is_string($table) && $table !== '' ? $table : 'cache';
    }

    private function connection(): Connection
    {
        if (!$this->database instanceof Connection) {
            throw new ConfigurationException(
                'Cache driver "database" membutuhkan koneksi database. Daftarkan DatabaseServiceProvider lebih dulu.',
            );
        }

        return $this->database;
    }
}
