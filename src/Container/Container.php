<?php

declare(strict_types=1);

namespace SmileCore\Container;

use Closure;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use SmileCore\Container\Exception\ContainerException;
use SmileCore\Container\Exception\NotFoundException;

/**
 * Minimal PSR-11 container: explicit factories, shared instances, and constructor autowiring.
 *
 * Autowiring only resolves class-typed parameters. Scalars are never guessed: a scalar
 * parameter without a default value makes resolution fail loudly.
 */
final class Container implements ContainerInterface
{
    /**
     * @var array<string, Closure(self): mixed>
     */
    private array $factories = [];

    /**
     * @var array<string, bool>
     */
    private array $shared = [];

    /**
     * @var array<string, mixed>
     */
    private array $instances = [];

    /**
     * @var array<string, true>
     */
    private array $resolving = [];

    /**
     * @param Closure(self): mixed $factory
     */
    public function bind(string $id, Closure $factory): void
    {
        $this->factories[$id] = $factory;
        $this->shared[$id] = false;
        unset($this->instances[$id]);
    }

    /**
     * @param Closure(self): mixed $factory
     */
    public function singleton(string $id, Closure $factory): void
    {
        $this->factories[$id] = $factory;
        $this->shared[$id] = true;
        unset($this->instances[$id]);
    }

    public function instance(string $id, object $instance): void
    {
        $this->instances[$id] = $instance;

        if (is_a($instance, $id)) {
            $this->instances[$instance::class] = $instance;
        }
    }

    public function has(string $id): bool
    {
        return isset($this->factories[$id]) || isset($this->instances[$id]) || class_exists($id);
    }

    public function get(string $id): mixed
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }

        if (isset($this->resolving[$id])) {
            throw ContainerException::circularDependency($id);
        }

        $this->resolving[$id] = true;

        try {
            $value = $this->resolve($id);
        } finally {
            unset($this->resolving[$id]);
        }

        if (($this->shared[$id] ?? false) === true && is_object($value)) {
            $this->instances[$id] = $value;
        }

        return $value;
    }

    private function resolve(string $id): mixed
    {
        if ($id === self::class || $id === ContainerInterface::class) {
            return $this;
        }

        if (isset($this->factories[$id])) {
            return ($this->factories[$id])($this);
        }

        if (!class_exists($id)) {
            throw NotFoundException::forId($id);
        }

        return $this->build($id);
    }

    /**
     * @param class-string $class
     */
    private function build(string $class): object
    {
        $reflection = new ReflectionClass($class);

        if (!$reflection->isInstantiable()) {
            throw ContainerException::cannotResolve($class, 'kelas bukan instansiable (abstract/interface).');
        }

        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            return $reflection->newInstance();
        }

        $arguments = [];

        foreach ($constructor->getParameters() as $parameter) {
            $arguments[] = $this->resolveParameter($class, $parameter);
        }

        return $reflection->newInstanceArgs($arguments);
    }

    private function resolveParameter(string $class, ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();

        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            /** @var class-string $dependency */
            $dependency = $type->getName();

            if ($dependency === self::class || $dependency === ContainerInterface::class) {
                return $this;
            }

            if ($this->has($dependency)) {
                return $this->get($dependency);
            }

            if ($parameter->allowsNull()) {
                return null;
            }

            throw ContainerException::cannotResolve(
                $class,
                sprintf('parameter $%s membutuhkan "%s" yang tidak terdaftar.', $parameter->getName(), $dependency),
            );
        }

        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        if ($parameter->allowsNull()) {
            return null;
        }

        throw ContainerException::cannotResolve(
            $class,
            sprintf('parameter $%s bertipe skalar tanpa nilai default.', $parameter->getName()),
        );
    }
}
