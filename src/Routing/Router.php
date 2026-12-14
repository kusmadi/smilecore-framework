<?php

declare(strict_types=1);

namespace SmileCore\Routing;

use Closure;
use FastRoute\Dispatcher;
use FastRoute\RouteCollector;
use FastRoute\RouteParser\Std;

use function FastRoute\simpleDispatcher;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use SmileCore\Exception\SmileException;
use SmileCore\Http\Exception\MethodNotAllowedHttpException;
use SmileCore\Http\Exception\NotFoundHttpException;

/**
 * Route registry and dispatcher.
 *
 * FastRoute only performs matching; groups, prefixes, names, middleware, and the
 * 404/405 distinction are SmileCore's own layer (ADR-0003).
 */
final class Router
{
    /**
     * @var list<Route>
     */
    private array $routes = [];

    /**
     * @var list<array{prefix: string, as: string, middleware: list<MiddlewareInterface|string>}>
     */
    private array $groupStack = [];

    private ?Dispatcher $dispatcher = null;

    /**
     * @var array<int, Route>
     */
    private array $index = [];

    private ?Route $last = null;

    /**
     * @param callable|array{class-string, string}|string $action
     */
    public function get(string $path, mixed $action): Route
    {
        return $this->add('GET', $path, $action);
    }

    /**
     * @param callable|array{class-string, string}|string $action
     */
    public function post(string $path, mixed $action): Route
    {
        return $this->add('POST', $path, $action);
    }

    /**
     * @param callable|array{class-string, string}|string $action
     */
    public function put(string $path, mixed $action): Route
    {
        return $this->add('PUT', $path, $action);
    }

    /**
     * @param callable|array{class-string, string}|string $action
     */
    public function patch(string $path, mixed $action): Route
    {
        return $this->add('PATCH', $path, $action);
    }

    /**
     * @param callable|array{class-string, string}|string $action
     */
    public function delete(string $path, mixed $action): Route
    {
        return $this->add('DELETE', $path, $action);
    }

    /**
     * @param array{prefix?: string, as?: string, middleware?: list<MiddlewareInterface|string>} $attributes
     * @param Closure(self): void $routes
     */
    public function group(array $attributes, Closure $routes): void
    {
        $this->groupStack[] = [
            'prefix' => trim((string) ($attributes['prefix'] ?? ''), '/'),
            'as' => (string) ($attributes['as'] ?? ''),
            'middleware' => array_values((array) ($attributes['middleware'] ?? [])),
        ];

        try {
            $routes($this);
        } finally {
            array_pop($this->groupStack);
        }
    }

    /**
     * Names the most recently registered route, for chaining off `get()`/`post()`.
     */
    public function name(string $name): Route
    {
        return $this->lastRoute()->name($name);
    }

    /**
     * @param callable|array{class-string, string}|string $action
     */
    public function add(string $method, string $path, mixed $action): Route
    {
        $route = new Route(
            strtoupper($method),
            $this->prefixPath($path),
            $action,
            $this->namePrefix(),
            $this->groupMiddleware(),
        );

        $this->routes[] = $route;
        $this->last = $route;
        $this->dispatcher = null;

        return $route;
    }

    /**
     * @return list<Route>
     */
    public function routes(): array
    {
        return $this->routes;
    }

    public function routeByName(string $name): Route
    {
        foreach ($this->routes as $route) {
            if ($route->getName() === $name) {
                return $route;
            }
        }

        throw new SmileException(sprintf('Route dengan nama "%s" tidak ditemukan.', $name));
    }

    /**
     * @throws NotFoundHttpException
     * @throws MethodNotAllowedHttpException
     */
    public function dispatch(ServerRequestInterface $request): RouteMatch
    {
        $result = $this->dispatcher()->dispatch($request->getMethod(), $request->getUri()->getPath());

        if ($result[0] === Dispatcher::FOUND) {
            $route = $this->index[$result[1]] ?? null;

            if ($route === null) {
                throw new NotFoundHttpException();
            }

            return new RouteMatch($route, $result[2]);
        }

        if ($result[0] === Dispatcher::METHOD_NOT_ALLOWED) {
            /** @var list<string> $allowed */
            $allowed = $result[1];

            throw new MethodNotAllowedHttpException($allowed);
        }

        throw new NotFoundHttpException();
    }

    private function dispatcher(): Dispatcher
    {
        if ($this->dispatcher instanceof Dispatcher) {
            return $this->dispatcher;
        }

        $this->index = [];
        $routes = [];

        foreach ($this->routes as $position => $route) {
            $this->index[$position] = $route;
            $routes[] = [$route->method, $this->compiledPath($route), $position];
        }

        $this->dispatcher = simpleDispatcher(
            static function (RouteCollector $collector) use ($routes): void {
                foreach ($routes as $definition) {
                    $collector->addRoute($definition[0], $definition[1], $definition[2]);
                }
            },
            ['routeParser' => new Std()],
        );

        return $this->dispatcher;
    }

    private function compiledPath(Route $route): string
    {
        $wheres = $route->wheres();

        if ($wheres === []) {
            return $route->path;
        }

        return (string) preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static function (array $matches) use ($wheres): string {
                $name = $matches[1];

                return isset($wheres[$name])
                    ? sprintf('{%s:%s}', $name, $wheres[$name])
                    : $matches[0];
            },
            $route->path,
        );
    }

    private function prefixPath(string $path): string
    {
        $prefixes = array_filter(array_map(
            static fn (array $group): string => $group['prefix'],
            $this->groupStack,
        ));

        $combined = trim(implode('/', $prefixes) . '/' . trim($path, '/'), '/');

        return $combined === '' ? '/' : '/' . $combined;
    }

    private function namePrefix(): string
    {
        return implode('', array_map(
            static fn (array $group): string => $group['as'],
            $this->groupStack,
        ));
    }

    /**
     * @return list<MiddlewareInterface|string>
     */
    private function groupMiddleware(): array
    {
        $middleware = [];

        foreach ($this->groupStack as $group) {
            foreach ($group['middleware'] as $entry) {
                $middleware[] = $entry;
            }
        }

        return $middleware;
    }

    private function lastRoute(): Route
    {
        if (!$this->last instanceof Route) {
            throw new SmileException('Belum ada route yang dapat diberi nama.');
        }

        return $this->last;
    }
}
