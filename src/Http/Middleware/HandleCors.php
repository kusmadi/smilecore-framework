<?php

declare(strict_types=1);

namespace SmileCore\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SmileCore\Http\Response;

/**
 * Explicit CORS policy (blueprint §30 no. 9).
 *
 * Deny by default: no `Access-Control-Allow-Origin` is emitted unless the request `Origin`
 * exactly matches `security.cors.allowed_origins`. The request origin is never reflected
 * blindly, and `*` is refused when credentials are enabled.
 */
final class HandleCors implements MiddlewareInterface
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(private readonly array $config = [])
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $origin = $request->getHeaderLine('Origin');

        if (!$this->enabled() || $origin === '' || !$this->allowsOrigin($origin)) {
            return $handler->handle($request);
        }

        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            return $this->headers(Response::noContent(), $origin);
        }

        return $this->headers($handler->handle($request), $origin);
    }

    private function headers(ResponseInterface $response, string $origin): ResponseInterface
    {
        $response = $response
            ->withHeader('Access-Control-Allow-Origin', $origin)
            ->withHeader('Vary', $this->mergeVary($response->getHeaderLine('Vary')))
            ->withHeader('Access-Control-Allow-Methods', $this->methods())
            ->withHeader('Access-Control-Allow-Headers', $this->list('allowed_headers', 'Content-Type, Accept, Authorization, X-CSRF-TOKEN, X-Requested-With'));

        if ($this->bool('credentials', false)) {
            $response = $response->withHeader('Access-Control-Allow-Credentials', 'true');
        }

        $exposed = $this->list('exposed_headers', '');

        if ($exposed !== '') {
            $response = $response->withHeader('Access-Control-Expose-Headers', $exposed);
        }

        return $response->withHeader('Access-Control-Max-Age', (string) max(0, $this->int('max_age', 600)));
    }

    private function enabled(): bool
    {
        return $this->bool('enabled', false);
    }

    private function allowsOrigin(string $origin): bool
    {
        if (preg_match('/^https?:\/\/[A-Za-z0-9.\-:\[\]]+$/', $origin) !== 1) {
            return false;
        }

        foreach ($this->origins() as $allowed) {
            if ($allowed === '*') {
                return !$this->bool('credentials', false);
            }

            if (hash_equals($allowed, $origin)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function origins(): array
    {
        $origins = $this->config['allowed_origins'] ?? [];

        if (is_string($origins)) {
            $origins = [$origins];
        }

        if (!is_array($origins)) {
            return [];
        }

        $list = [];

        foreach ($origins as $origin) {
            if (is_string($origin) && $origin !== '') {
                $list[] = rtrim($origin, '/');
            }
        }

        return $list;
    }

    private function methods(): string
    {
        return $this->list('allowed_methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
    }

    private function list(string $key, string $default): string
    {
        $value = $this->config[$key] ?? $default;

        if (is_string($value)) {
            return $value;
        }

        if (is_array($value)) {
            $parts = array_values(array_filter($value, static fn (mixed $entry): bool => is_string($entry)));

            return implode(', ', $parts);
        }

        return $default;
    }

    private function mergeVary(string $current): string
    {
        $parts = array_filter(array_map('trim', explode(',', $current)));

        if (!in_array('Origin', $parts, true)) {
            $parts[] = 'Origin';
        }

        return implode(', ', $parts);
    }

    private function bool(string $key, bool $default): bool
    {
        $value = $this->config[$key] ?? $default;

        return is_bool($value) ? $value : $default;
    }

    private function int(string $key, int $default): int
    {
        $value = $this->config[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }
}
