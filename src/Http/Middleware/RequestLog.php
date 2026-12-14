<?php

declare(strict_types=1);

namespace SmileCore\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SmileCore\Http\ClientIp;

/**
 * Appends one line per request to an access log.
 *
 * Opt-in: add the class to `http.middleware` after `TrustProxies` and `RequestId`, so the
 * line carries the real visitor address and a correlation id. The query string is not
 * logged, because it can contain tokens or personal data.
 */
final class RequestLog implements MiddlewareInterface
{
    public function __construct(private readonly string $path)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $start = hrtime(true);
        $status = 500;

        try {
            $response = $handler->handle($request);
            $status = $response->getStatusCode();

            return $response;
        } finally {
            $this->write($request, $status, $start);
        }
    }

    private function write(ServerRequestInterface $request, int $status, int $start): void
    {
        $directory = dirname($this->path);

        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $requestId = $request->getAttribute(RequestId::ATTRIBUTE);

        $line = sprintf(
            "[%s]%s ip=%s %s %s status=%d ms=%.1f\n",
            gmdate('Y-m-d H:i:s'),
            is_string($requestId) && $requestId !== '' ? ' request_id=' . $this->safe($requestId) : '',
            $this->safeIp(ClientIp::from($request)),
            $this->safe($request->getMethod()),
            $this->safe($request->getUri()->getPath()),
            $status,
            (hrtime(true) - $start) / 1_000_000,
        );

        @file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX);
    }

    private function safeIp(string $ip): string
    {
        $ip = trim($ip);

        return filter_var($ip, FILTER_VALIDATE_IP) === false ? 'unknown' : $ip;
    }

    /**
     * Keeps one log entry on one line, so a request cannot inject extra lines.
     */
    private function safe(string $value): string
    {
        $clean = preg_replace('/[^\x20-\x7E]/', '', $value) ?? '';

        return $clean === '' ? '-' : $clean;
    }
}
