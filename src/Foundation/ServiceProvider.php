<?php

declare(strict_types=1);

namespace SmileCore\Foundation;

/**
 * Extension point for application and package startup code.
 *
 * `register()` runs before the application is booted and must only bind things into the
 * container. `boot()` runs after every provider has registered, so it may resolve services.
 */
abstract class ServiceProvider
{
    public function __construct(protected readonly Application $app)
    {
    }

    abstract public function register(): void;

    public function boot(): void
    {
        // Optional.
    }
}
