<?php

declare(strict_types=1);

namespace SmileCore\Http\Middleware;

use Psr\Http\Server\MiddlewareInterface;

/**
 * Middleware that takes a parameter from a route definition such as `can:students.create`.
 *
 * Pipeline resolves `Class:argument` from the container and asks the middleware to bind the
 * argument before the request runs, which keeps route files declarative.
 */
interface MiddlewareWithArgument extends MiddlewareInterface
{
    public function withArgument(string $argument): self;
}
