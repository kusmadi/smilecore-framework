<?php

declare(strict_types=1);

namespace SmileCore\Api\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SmileCore\Api\ApiRequest;

/**
 * Tags every response with the API version and marks deprecated versions.
 *
 * The version is also a request attribute, so a controller can branch on it without parsing
 * the path.
 */
final class ApiVersion implements MiddlewareInterface
{
    public function __construct(
        private readonly string $version,
        private readonly bool $deprecated = false,
        private readonly ?string $sunset = null,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $request = $request->withAttribute(ApiRequest::VERSION_ATTRIBUTE, $this->version);
        $response = $handler->handle($request)->withHeader('X-API-Version', $this->version);

        if (!$this->deprecated) {
            return $response;
        }

        $response = $response->withHeader('Deprecation', 'true');

        if ($this->sunset !== null && $this->sunset !== '') {
            $response = $response->withHeader('Sunset', $this->sunset);
        }

        return $response;
    }
}
