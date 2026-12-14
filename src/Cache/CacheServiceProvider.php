<?php

declare(strict_types=1);

namespace SmileCore\Cache;

use Psr\Container\ContainerInterface;
use SmileCore\Database\Connection\Connection;
use SmileCore\Foundation\ServiceProvider;

/**
 * Binds the cache engine (blueprint §35) and registers it before the HTTP provider so that
 * rate limiting and other middleware can use it.
 */
final class CacheServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $container = $this->app->container();

        $container->singleton(
            CacheManager::class,
            function (ContainerInterface $c): CacheManager {
                $config = (array) $this->app->config('cache', []);
                $driver = $this->defaultDriver($config);

                return new CacheManager(
                    $config,
                    $this->app->basePath(),
                    $driver === 'database' ? $c->get(Connection::class) : null,
                );
            },
        );
        $container->singleton(
            Cache::class,
            static fn (ContainerInterface $c): Cache => $c->get(CacheManager::class)->cache(),
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    private function defaultDriver(array $config): string
    {
        $default = $config['default'] ?? 'file';
        $stores = $config['stores'] ?? [];

        if (!is_string($default) || !is_array($stores) || !is_array($stores[$default] ?? null)) {
            return is_string($default) ? $default : 'file';
        }

        $driver = $stores[$default]['driver'] ?? $default;

        return is_string($driver) ? $driver : $default;
    }
}
