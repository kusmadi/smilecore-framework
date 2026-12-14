<?php

declare(strict_types=1);

namespace SmileCore\Storage;

use Psr\Container\ContainerInterface;
use SmileCore\Foundation\ServiceProvider;

/**
 * Binds the storage engine and the upload validator (blueprint §32).
 */
final class StorageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $container = $this->app->container();

        $container->singleton(
            StorageManager::class,
            fn (): StorageManager => new StorageManager(
                (array) $this->app->config('storage', []),
                $this->app->basePath(),
            ),
        );
        $container->singleton(
            Upload::class,
            fn (ContainerInterface $c): Upload => new Upload(
                $c->get(StorageManager::class),
                (array) $this->app->config('storage.uploads', []),
            ),
        );
    }
}
