<?php

declare(strict_types=1);

namespace SmileCore\Routing;

use Psr\Http\Server\MiddlewareInterface;

/**
 * One registered route.
 *
 * A route is configured during registration (`->name()`, `->middleware()`, `->where()`); after
 * the router has dispatched, treat it as read-only.
 */
final class Route
{
    /**
     * @var list<MiddlewareInterface|string>
     */
    private array $middleware;

    /**
     * @var array<string, string>
     */
    private array $wheres = [];

    private ?string $name = null;

    /**
     * @param callable|array{class-string, string}|string $action
     * @param list<MiddlewareInterface|string> $middleware
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly mixed $action,
        private readonly string $namePrefix = '',
        array $middleware = [],
    ) {
        $this->middleware = $middleware;
    }

    public function name(string $name): self
    {
        $this->name = $this->namePrefix . $name;

        return $this;
    }

    public function middleware(MiddlewareInterface|string ...$middleware): self
    {
        foreach ($middleware as $entry) {
            $this->middleware[] = $entry;
        }

        return $this;
    }

    public function where(string $parameter, string $pattern): self
    {
        $this->wheres[$parameter] = $pattern;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * @return list<MiddlewareInterface|string>
     */
    public function middlewareList(): array
    {
        return $this->middleware;
    }

    /**
     * @return array<string, string>
     */
    public function wheres(): array
    {
        return $this->wheres;
    }
}
