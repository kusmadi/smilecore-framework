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

    private const PATTERN = '/^[A-Za-z0-9._\-]{8,64}$/';

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $request = self::assign($request);
        $id = $request->getAttribute(self::ATTRIBUTE);
        $id = is_string($id) ? $id : bin2hex(random_bytes(8));

        $response = $handler->handle($request);

        return $response->hasHeader(self::HEADER) ? $response : $response->withHeader(self::HEADER, $id);
    }

    /**
     * Assigns one correlation id before the pipeline starts. The kernel calls this so an
     * exception thrown by a global middleware still logs and returns the same id, and a
     * RequestId middleware later in the pipeline keeps the existing attribute.
     *
     * @internal dipanggil Kernel; bukan bagian API publik.
     */
    public static function assign(ServerRequestInterface $request): ServerRequestInterface
    {
        $existing = $request->getAttribute(self::ATTRIBUTE);

        if (is_string($existing) && preg_match(self::PATTERN, $existing) === 1) {
            return $request;
        }

        return $request->withAttribute(self::ATTRIBUTE, self::incoming($request) ?? bin2hex(random_bytes(8)));
    }

    private static function incoming(ServerRequestInterface $request): ?string
    {
        $value = trim($request->getHeaderLine(self::HEADER));

        return preg_match(self::PATTERN, $value) === 1 ? $value : null;
    }

}
