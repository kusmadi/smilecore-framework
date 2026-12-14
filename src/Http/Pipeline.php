<?php

declare(strict_types=1);

namespace SmileCore\Http;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SmileCore\Exception\SmileException;
use SmileCore\Http\Middleware\MiddlewareWithArgument;

/**
 * PSR-15 pipeline. Middleware are executed in the order given: the first entry is the
 * outermost layer, so it sees the request first and the response last.
 *
 * Entries may be MiddlewareInterface instances or class-strings resolved from the container
 * (which allows constructor injection and config-driven middleware).
 *
 * @internal
 */
final class Pipeline
{
    /**
     * @param list<MiddlewareInterface|string> $middleware
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly array $middleware = [],
    ) {
    }

    public function handle(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $next = $handler;

        foreach (array_reverse($this->middleware) as $definition) {
            $middleware = $this->resolve($definition);
            $next = new class ($middleware, $next) implements RequestHandlerInterface {
                public function __construct(
                    private readonly MiddlewareInterface $middleware,
                    private readonly RequestHandlerInterface $next,
                ) {
                }

                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return $this->middleware->process($request, $this->next);
                }
            };
        }

        return $next->handle($request);
    }

    private function resolve(MiddlewareInterface|string $definition): MiddlewareInterface
    {
        if ($definition instanceof MiddlewareInterface) {
            return $definition;
        }

        $class = $definition;
        $argument = null;

        if (str_contains($class, ':')) {
            [$class, $argument] = explode(':', $class, 2);
        }

        $middleware = $this->container->get($class);

        if (!$middleware instanceof MiddlewareInterface) {
            throw new SmileException(sprintf(
                'Middleware "%s" harus mengimplementasikan %s, mendapat %s.',
                $class,
                MiddlewareInterface::class,
                get_debug_type($middleware),
            ));
        }

        if ($argument !== null) {
            if (!$middleware instanceof MiddlewareWithArgument) {
                throw new SmileException(sprintf(
                    'Middleware "%s" tidak menerima parameter "%s".',
                    $class,
                    $argument,
                ));
            }

            $middleware = $middleware->withArgument($argument);
        }

        return $middleware;
    }
}
