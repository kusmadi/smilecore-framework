<?php

declare(strict_types=1);

namespace SmileCore\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SmileCore\Exception\SmileException;
use SmileCore\Http\Response;
use SmileCore\Security\Csrf;
use SmileCore\Session\Session;

/**
 * Rejects state-changing requests without a valid CSRF token (blueprint §13.1 no. 3).
 *
 * Runs after StartSession. Safe methods pass through; paths listed in `security.csrf_except`
 * are exempt (for webhook endpoints that authenticate another way).
 */
final class VerifyCsrfToken implements MiddlewareInterface
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * @param list<string> $except fnmatch patterns, e.g. `api/webhooks/*`
     */
    public function __construct(
        private readonly Csrf $csrf,
        private readonly array $except = [],
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->isSafe($request) || $this->isExempt($request) || $this->hasBearerToken($request)) {
            return $handler->handle($request);
        }

        $session = $request->getAttribute(Session::class);

        if (!$session instanceof Session) {
            throw new SmileException('VerifyCsrfToken harus dijalankan setelah StartSession.');
        }

        $token = $this->tokenFrom($request);

        if ($token === null || !$this->csrf->validate($session, $token)) {
            return Response::html(
                "<!doctype html>\n<html lang=\"id\"><head><meta charset=\"utf-8\"><title>403</title></head>"
                . '<body><h1>403 — Permintaan ditolak</h1>'
                . '<p>Token CSRF tidak valid atau sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.</p>'
                . '</body></html>',
                403,
            );
        }

        return $handler->handle($request);
    }

    private function isSafe(ServerRequestInterface $request): bool
    {
        return in_array(strtoupper($request->getMethod()), self::SAFE_METHODS, true);
    }

    /**
     * A Bearer token proves the caller is not relying on an ambient browser cookie: browsers
     * never attach it automatically and cross-site forms cannot set the header, so CSRF does
     * not apply. This exemption is limited to `/api/*` routes; a web form route must never
     * lose CSRF protection just because the client sent an arbitrary Authorization header.
     */
    private function hasBearerToken(ServerRequestInterface $request): bool
    {
        if (preg_match('/^Bearer\s+\S+$/i', trim($request->getHeaderLine('Authorization'))) !== 1) {
            return false;
        }

        $path = ltrim($request->getUri()->getPath(), '/');

        return $path === 'api' || str_starts_with($path, 'api/');
    }

    private function isExempt(ServerRequestInterface $request): bool
    {
        $path = ltrim($request->getUri()->getPath(), '/');

        foreach ($this->except as $pattern) {
            if (fnmatch($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    private function tokenFrom(ServerRequestInterface $request): ?string
    {
        $body = $request->getParsedBody();

        if (is_array($body) && isset($body[Csrf::INPUT_NAME]) && is_string($body[Csrf::INPUT_NAME])) {
            return $body[Csrf::INPUT_NAME];
        }

        $header = $request->getHeaderLine(Csrf::HEADER_NAME);

        return $header !== '' ? $header : null;
    }
}
