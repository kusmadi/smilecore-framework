<?php

declare(strict_types=1);

namespace SmileCore\Http;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionFunctionAbstract;
use ReflectionNamedType;
use ReflectionParameter;
use SmileCore\Exception\SmileException;

/**
 * Resolves controller/callable arguments by type and route parameter name.
 *
 * Order of precedence: a request attribute matching the class type (e.g. the current
 * Session), the route parameter with the same name, the container, then the default value.
 * Scalars are never invented: an unresolvable scalar fails loudly.
 *
 * @internal
 */
final class ArgumentResolver
{
    public function __construct(private readonly ContainerInterface $container)
    {
    }

    /**
     * @param array<string, string> $routeParameters
     *
     * @return list<mixed>
     */
    public function resolve(
        ReflectionFunctionAbstract $function,
        ServerRequestInterface $request,
        array $routeParameters = [],
    ): array {
        $arguments = [];

        foreach ($function->getParameters() as $parameter) {
            $arguments[] = $this->resolveParameter($function, $parameter, $request, $routeParameters);
        }

        return $arguments;
    }

    /**
     * @param array<string, string> $routeParameters
     */
    private function resolveParameter(
        ReflectionFunctionAbstract $function,
        ReflectionParameter $parameter,
        ServerRequestInterface $request,
        array $routeParameters,
    ): mixed {
        $type = $parameter->getType();
        $name = $parameter->getName();

        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            $class = $type->getName();

            if ($request instanceof $class) {
                return $request;
            }

            $attribute = $request->getAttribute($class);

            if ($attribute instanceof $class) {
                return $attribute;
            }

            if ($this->container->has($class)) {
                return $this->container->get($class);
            }

            if ($parameter->isDefaultValueAvailable()) {
                return $parameter->getDefaultValue();
            }

            throw new SmileException(sprintf(
                '%s(): parameter $%s bertipe "%s" tidak dapat di-resolve.',
                $function->getName(),
                $name,
                $class,
            ));
        }

        if (array_key_exists($name, $routeParameters)) {
            return $this->cast($routeParameters[$name], $type instanceof ReflectionNamedType ? $type->getName() : null);
        }

        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        if ($parameter->allowsNull()) {
            return null;
        }

        if ($parameter->isVariadic()) {
            return [];
        }

        throw new SmileException(sprintf(
            '%s(): parameter $%s tidak memiliki nilai (bukan route parameter dan tanpa default).',
            $function->getName(),
            $name,
        ));
    }

    private function cast(string $value, ?string $type): mixed
    {
        return match ($type) {
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            default => $value,
        };
    }
}
