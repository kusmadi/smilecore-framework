<?php

declare(strict_types=1);

namespace SmileCore\Event;

use Psr\Container\ContainerInterface;
use SmileCore\Exception\SmileException;

/**
 * Synchronous in-process event dispatcher (blueprint §33).
 *
 * Listener order is registration order. A `*` listener receives every event after the
 * listeners registered for that exact event. Dispatch depth is capped so an accidental
 * event loop fails loudly instead of exhausting memory.
 */
final class EventDispatcher
{
    public const WILDCARD = '*';

    private const MAX_DEPTH = 32;

    /**
     * @var array<string, list<callable|string|array{0: string, 1: string}>>
     */
    private array $listeners = [];

    private int $depth = 0;

    public function __construct(private readonly ?ContainerInterface $container = null)
    {
    }

    /**
     * Listeners may be a callable, an invokable class name, or `Class@method`.
     */
    public function listen(string $event, mixed $listener): void
    {
        if ($event === '') {
            throw new SmileException('Nama event tidak boleh kosong.');
        }

        $this->listeners[$event][] = $this->normalizeListener($listener);
    }

    public function subscribe(EventSubscriber|string $subscriber): void
    {
        $instance = is_string($subscriber) ? $this->resolve($subscriber) : $subscriber;

        if (!$instance instanceof EventSubscriber) {
            throw new SmileException(sprintf('Subscriber "%s" harus mengimplementasikan %s.', $instance::class, EventSubscriber::class));
        }

        $instance->subscribe($this);
    }

    public function hasListeners(string $event): bool
    {
        return ($this->listeners[$event] ?? []) !== [] || ($this->listeners[self::WILDCARD] ?? []) !== [];
    }

    public function dispatch(object $event): object
    {
        if ($this->depth >= self::MAX_DEPTH) {
            throw new SmileException(sprintf(
                'Event "%s" melebihi kedalaman dispatch %d. Periksa listener yang memicu event yang sama.',
                $event::class,
                self::MAX_DEPTH,
            ));
        }

        $this->depth++;

        try {
            foreach ($this->listeners[$event::class] ?? [] as $listener) {
                $this->invoke($listener, $event);
            }

            foreach ($this->listeners[self::WILDCARD] ?? [] as $listener) {
                $this->invoke($listener, $event);
            }
        } finally {
            $this->depth--;
        }

        return $event;
    }

    /**
     * @return list<callable|string|array{0: string, 1: string}>
     */
    public function listenersFor(string $event): array
    {
        return $this->listeners[$event] ?? [];
    }

    /**
     * @return callable|string|array{0: string, 1: string}
     */
    private function normalizeListener(mixed $listener): callable|string|array
    {
        if (is_string($listener) && $listener !== '') {
            return $listener;
        }

        if (
            is_array($listener)
            && array_key_exists(0, $listener)
            && array_key_exists(1, $listener)
            && is_string($listener[0])
            && is_string($listener[1])
            && $listener[0] !== ''
            && $listener[1] !== ''
        ) {
            return [$listener[0], $listener[1]];
        }

        if (is_callable($listener)) {
            /** @var callable $listener */
            return $listener;
        }

        throw new SmileException('Listener harus callable, nama kelas invokable, atau [Kelas::class, \'method\'].');
    }

    /**
     * @param callable|string|array{0: string, 1: string} $listener
     */
    private function invoke(callable|string|array $listener, object $event): void
    {
        if (is_string($listener)) {
            if (str_contains($listener, '@')) {
                [$class, $method] = explode('@', $listener, 2);
                $this->invokeMethod($class, $method, $event);

                return;
            }

            $instance = $this->resolve($listener);

            if (!is_callable($instance)) {
                throw new SmileException(sprintf(
                    'Listener "%s" harus invokable (__invoke) atau memakai format "Kelas@method".',
                    $listener,
                ));
            }

            $instance($event);

            return;
        }

        if (is_array($listener)) {
            $class = $listener[0];
            $method = $listener[1];

            if (!is_string($class) || !is_string($method)) {
                throw new SmileException('Listener array harus berisi [Kelas::class, \'method\'].');
            }

            $this->invokeMethod($class, $method, $event);

            return;
        }

        $listener($event);
    }

    private function invokeMethod(string $class, string $method, object $event): void
    {
        $instance = $this->resolve($class);

        if (!method_exists($instance, $method)) {
            throw new SmileException(sprintf('Listener "%s::%s" tidak ditemukan.', $class, $method));
        }

        $instance->{$method}($event);
    }

    private function resolve(string $class): object
    {
        if ($this->container instanceof ContainerInterface && $this->container->has($class)) {
            $resolved = $this->container->get($class);

            if (!is_object($resolved)) {
                throw new SmileException(sprintf('Container mengembalikan nilai non-objek untuk "%s".', $class));
            }

            return $resolved;
        }

        if (!class_exists($class)) {
            throw new SmileException(sprintf('Listener "%s" tidak ditemukan.', $class));
        }

        return new $class();
    }

}
