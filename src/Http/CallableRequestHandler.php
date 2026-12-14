<?php

declare(strict_types=1);

namespace SmileCore\Http;

use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Adapts a closure to a PSR-15 handler for Pipeline and Kernel.
 *
 * @internal
 */
final class CallableRequestHandler implements RequestHandlerInterface
{
    /**
     * @param Closure(ServerRequestInterface): ResponseInterface $handler
     */
    public function __construct(private readonly Closure $handler)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return ($this->handler)($request);
    }
}
