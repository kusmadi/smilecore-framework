<?php

declare(strict_types=1);

namespace SmileCore\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SmileCore\Session\Session;
use SmileCore\Session\SessionManager;

/**
 * Loads the session, exposes it to controllers via the request attribute `Session::class`,
 * and writes the session cookie on the outgoing response.
 */
final class StartSession implements MiddlewareInterface
{
    public function __construct(private readonly SessionManager $sessions)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $session = $this->sessions->start($request);

        $request = $request
            ->withAttribute(Session::class, $session)
            ->withAttribute('session', $session);

        $response = $handler->handle($request);

        return $this->sessions->commit($session, $response);
    }
}
