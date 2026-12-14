<?php

declare(strict_types=1);

namespace SmileCore\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Assigns a correlation id to every request (blueprint §39: request ID, log correlation).
 *
 * An incoming `X-Request-ID` is reused only when it matches a strict charset/length pattern,
 * so a client cannot inject arbitrary text into logs. The id is exposed as the
 * `request_id` request attribute and echoed in the response header.
 */
final class RequestId implements MiddlewareInterface
{
    public const ATTRIBUTE = 'request_id';

    public const HEADER = 'X-Request-ID';

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $id = $this->incoming($request) ?? bin2hex(random_bytes(8));

        $response = $handler->handle($request->withAttribute(self::ATTRIBUTE, $id));

        return $response->hasHeader(self::HEADER) ? $response : $response->withHeader(self::HEADER, $id);
    }

    private function incoming(ServerRequestInterface $request): ?string
    {
        $value = trim($request->getHeaderLine(self::HEADER));

        return preg_match('/^[A-Za-z0-9._\-]{8,64}$/', $value) === 1 ? $value : null;
    }
}
