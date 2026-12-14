<?php

declare(strict_types=1);

namespace SmileCore\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SmileCore\Http\Response;

/**
 * Rejects oversized request bodies before a controller or upload handler runs
 * (blueprint §30 no. 21).
 *
 * Both the declared `Content-Length` and the actual stream size are checked, because a chunked
 * request can omit the header. Upload limits in `storage.uploads.max_bytes` are a separate,
 * narrower limit enforced while reading an individual file.
 */
final class RequestSizeLimit implements MiddlewareInterface
{
    public function __construct(private readonly int $maxBytes = 10 * 1024 * 1024)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $max = max(1, $this->maxBytes);
        $declared = $request->getHeaderLine('Content-Length');

        if (is_numeric($declared) && (int) $declared > $max) {
            return $this->tooLarge($request, $max);
        }

        $size = $request->getBody()->getSize();

        if ($size !== null && $size > $max) {
            return $this->tooLarge($request, $max);
        }

        return $handler->handle($request);
    }

    private function tooLarge(ServerRequestInterface $request, int $max): ResponseInterface
    {
        $message = sprintf('Ukuran permintaan melebihi batas %d MB.', max(1, intdiv($max, 1024 * 1024)));

        if ($this->wantsJson($request)) {
            return Response::json(['error' => ['status' => 413, 'message' => $message]], 413);
        }

        return Response::html(
            '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>413</title></head>'
            . '<body><h1>413 — Permintaan terlalu besar</h1><p>' . htmlspecialchars($message, ENT_QUOTES) . '</p></body></html>',
            413,
        );
    }

    private function wantsJson(ServerRequestInterface $request): bool
    {
        return str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json')
            || str_starts_with($request->getUri()->getPath(), '/api/');
    }
}
