<?php

declare(strict_types=1);

namespace SmileCore\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SmileCore\Api\ApiResponse;
use SmileCore\Http\ClientIp;
use SmileCore\Http\Response;
use SmileCore\Security\RateLimiter;

/**
 * Route-level rate limiting (blueprint §30 no. 8).
 *
 * Usage in a route file: `->middleware('throttle:60,1')` — 60 requests per minute per
 * client address and path. The address comes from `ClientIp`, so a visitor behind a
 * trusted proxy gets the real address from `X-Forwarded-For`. The key is hashed so the
 * cache never contains raw addresses.
 */
final class ThrottleRequests implements MiddlewareWithArgument
{
    private int $maxAttempts = 60;

    private int $decaySeconds = 60;

    public function __construct(private readonly RateLimiter $limiter)
    {
    }

    public function withArgument(string $argument): self
    {
        $parts = explode(',', $argument);
        $max = trim($parts[0] ?? '');
        $minutes = trim($parts[1] ?? '1');

        if (preg_match('/^\d+$/', $max) !== 1 || (int) $max < 1) {
            throw new \InvalidArgumentException(sprintf(
                'Argumen throttle harus "maksimal,menit" dengan maksimal >= 1; mendapat "%s".',
                $argument,
            ));
        }

        if (preg_match('/^\d+$/', $minutes) !== 1 || (int) $minutes < 1) {
            throw new \InvalidArgumentException(sprintf(
                'Menit pada argumen throttle harus bilangan bulat >= 1; mendapat "%s".',
                $argument,
            ));
        }

        $clone = clone $this;
        $clone->maxAttempts = (int) $max;
        $clone->decaySeconds = (int) $minutes * 60;

        return $clone;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $key = $this->key($request);

        $result = $this->limiter->attempt($key, $this->maxAttempts, $this->decaySeconds);

        if (!$result['allowed']) {
            return $this->tooManyRequests($request, $result['retryAfter']);
        }

        $attempts = $result['attempts'];
        $response = $handler->handle($request);

        return $response
            ->withHeader('X-RateLimit-Limit', (string) $this->maxAttempts)
            ->withHeader('X-RateLimit-Remaining', (string) max(0, $this->maxAttempts - $attempts));
    }

    private function key(ServerRequestInterface $request): string
    {
        $address = ClientIp::from($request);
        $method = strtoupper($request->getMethod());
        $path = $request->getUri()->getPath();

        return hash('sha256', $method . '|' . $path . '|' . $address);
    }

    private function tooManyRequests(ServerRequestInterface $request, int $retryAfter): ResponseInterface
    {
        $retryAfter = max(1, $retryAfter);
        $headers = [
            'Retry-After' => (string) $retryAfter,
            'X-RateLimit-Limit' => (string) $this->maxAttempts,
            'X-RateLimit-Remaining' => '0',
        ];
        $message = sprintf('Terlalu banyak permintaan. Coba lagi dalam %d detik.', $retryAfter);

        if (str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json')
            || str_starts_with($request->getUri()->getPath(), '/api/')) {
            $requestId = $request->getAttribute(RequestId::ATTRIBUTE);

            return ApiResponse::error(
                'too_many_requests',
                $message,
                429,
                [],
                is_string($requestId) ? $requestId : null,
                $headers,
            );
        }

        return Response::html(
            '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>429</title></head>'
            . '<body><h1>429 — Terlalu banyak permintaan</h1><p>' . htmlspecialchars($message, ENT_QUOTES) . '</p></body></html>',
            429,
            $headers,
        );
    }
}
