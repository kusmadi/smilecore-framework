<?php

declare(strict_types=1);

namespace SmileCore\Http;

use Closure;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use ReflectionFunction;
use ReflectionMethod;
use SmileCore\Exception\SmileException;
use SmileCore\Http\Middleware\RequestId;
use SmileCore\Routing\RouteMatch;
use SmileCore\Routing\Router;
use Throwable;

/**
 * HTTP kernel: global middleware → routing → route middleware → controller → response.
 *
 * The kernel is the only place that turns a request into a response, which keeps error
 * handling, middleware order, and controller invocation identical for every entry point.
 */
final class Kernel
{
    /**
     * Dibuat oleh HttpServiceProvider; aplikasi mengambil kernel dari container.
     *
     * @internal menerima ArgumentResolver yang juga `@internal`, jadi constructor ini
     * tidak boleh menjadi jalur integrasi publik.
     *
     * @param list<MiddlewareInterface|string> $middleware
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Router $router,
        private readonly ArgumentResolver $arguments,
        private readonly ExceptionRenderer $errors,
        private readonly array $middleware = [],
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // Fix the correlation id before any middleware runs, so errors thrown by a global
        // middleware still carry the same id in the response and in the log.
        $request = RequestId::assign($request);

        try {
            return (new Pipeline($this->container, $this->middleware))->handle(
                $request,
                new CallableRequestHandler(fn (ServerRequestInterface $current): ResponseInterface => $this->dispatchSafely($current)),
            );
        } catch (Throwable $exception) {
            return $this->errors->render($exception, $request);
        }
    }

    /**
     * Renders routing, controller, and route-middleware errors inside the pipeline.
     *
     * The error response then travels back through the global middleware, so `RequestId`
     * keeps the correlation id and `RequestLog` records the status the client really gets
     * (404, 403, 500) instead of the initial 500 of an escaping exception.
     */
    private function dispatchSafely(ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->dispatch($request);
        } catch (Throwable $exception) {
            return $this->errors->render($exception, $request);
        }
    }

    private function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        $match = $this->router->dispatch($request);

        return (new Pipeline($this->container, $match->route->middlewareList()))->handle(
            $request,
            new CallableRequestHandler(fn (ServerRequestInterface $current): ResponseInterface => $this->invoke($match, $current)),
        );
    }

    private function invoke(RouteMatch $match, ServerRequestInterface $request): ResponseInterface
    {
        $action = $match->route->action;
        $result = null;

        if ($action instanceof Closure) {
            $reflection = new ReflectionFunction($action);
            $result = $reflection->invokeArgs($this->arguments->resolve($reflection, $request, $match->parameters));
        } elseif (is_string($action) && str_contains($action, '@')) {
            [$class, $method] = explode('@', $action, 2);
            $result = $this->callController($class, $method, $request, $match->parameters);
        } elseif (
            is_array($action)
            && array_key_exists(0, $action)
            && array_key_exists(1, $action)
            && is_string($action[0])
            && is_string($action[1])
        ) {
            $result = $this->callController($action[0], $action[1], $request, $match->parameters);
        } else {
            throw new SmileException('Format action route tidak dikenal. Gunakan Closure, [Controller::class, \'method\'], atau "Controller@method".');
        }

        if (!$result instanceof ResponseInterface) {
            throw new SmileException(sprintf(
                'Controller harus mengembalikan %s, mendapat %s.',
                ResponseInterface::class,
                get_debug_type($result),
            ));
        }

        return $result;
    }

    /**
     * @param array<string, string> $parameters
     */
    private function callController(string $class, string $method, ServerRequestInterface $request, array $parameters): mixed
    {
        $controller = $this->container->get($class);

        if (!method_exists($controller, $method)) {
            throw new SmileException(sprintf('Method "%s::%s" tidak ditemukan.', $class, $method));
        }

        $reflection = new ReflectionMethod($controller, $method);

        if (!$reflection->isPublic()) {
            throw new SmileException(sprintf('Method "%s::%s" harus public.', $class, $method));
        }

        return $reflection->invokeArgs($controller, $this->arguments->resolve($reflection, $request, $parameters));
    }
}
