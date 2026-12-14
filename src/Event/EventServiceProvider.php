<?php

declare(strict_types=1);

namespace SmileCore\Event;

use Psr\Container\ContainerInterface;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Foundation\ServiceProvider;

/**
 * Binds the dispatcher and loads listeners/subscribers from `config/event.php`.
 *
 * Listener classes are resolved lazily through the container, so a listener may depend on
 * services without being constructed at boot.
 */
final class EventServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->container()->singleton(
            EventDispatcher::class,
            static fn (ContainerInterface $c): EventDispatcher => new EventDispatcher($c),
        );
    }

    public function boot(): void
    {
        $dispatcher = $this->app->container()->get(EventDispatcher::class);

        if (!$dispatcher instanceof EventDispatcher) {
            throw new ConfigurationException('Binding EventDispatcher tidak valid.');
        }

        Event::useDispatcher($dispatcher);

        foreach ((array) $this->app->config('event.listeners', []) as $event => $listeners) {
            if (!is_string($event) || $event === '') {
                throw new ConfigurationException('event.listeners harus memakai nama kelas event sebagai key.');
            }

            foreach (is_array($listeners) ? $listeners : [$listeners] as $listener) {
                $dispatcher->listen($event, $listener);
            }
        }

        foreach ((array) $this->app->config('event.subscribers', []) as $subscriber) {
            if (!is_string($subscriber) || $subscriber === '') {
                throw new ConfigurationException('event.subscribers harus berisi nama kelas subscriber.');
            }

            $dispatcher->subscribe($subscriber);
        }
    }
}
