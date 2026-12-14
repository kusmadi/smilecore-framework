<?php

declare(strict_types=1);

namespace SmileCore\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use SmileCore\Api\ApiException;
use SmileCore\Api\ApiResponse;
use SmileCore\Exception\Handler;
use SmileCore\Http\Exception\HttpException;
use SmileCore\Http\Middleware\RequestId;
use SmileCore\Validation\ValidationException;
use Throwable;

/**
 * Converts exceptions into safe HTTP responses.
 *
 * Production output never contains exception messages, file paths, or traces; the detail is
 * written to the log instead (blueprint §13.1 no. 12). Debug output is opt-in.
 */
final class ExceptionRenderer
{
    public function __construct(
        private readonly bool $debug = false,
        private readonly ?Handler $logger = null,
    ) {
    }

    public function render(Throwable $exception, ServerRequestInterface $request): ResponseInterface
    {
        // The middleware normally provides the id; when an exception escapes the pipeline
        // itself, generate one so the log entry and the user-visible code still correlate.
        $attribute = $request->getAttribute(RequestId::ATTRIBUTE);
        $requestId = is_string($attribute) && $attribute !== '' ? $attribute : bin2hex(random_bytes(8));

        if ($exception instanceof ValidationException) {
            return $this->respondValidation($request, $exception, $requestId);
        }

        if ($exception instanceof ApiException) {
            return $this->respondApi($request, $exception, $requestId);
        }

        if ($exception instanceof HttpException) {
            if ($this->isApiRequest($request)) {
                return ApiResponse::error(
                    $this->errorCode($exception->status),
                    $exception->getMessage(),
                    $exception->status,
                    [],
                    $requestId,
                    $exception->headers,
                );
            }

            return $this->respond(
                $request,
                $exception->status,
                $this->title($exception->status),
                $exception->getMessage(),
                $exception->headers,
                null,
                $requestId,
            );
        }

        $this->logger?->report($exception, $requestId, ClientIp::from($request));

        $detail = null;

        if ($this->debug) {
            $detail = sprintf(
                "%s: %s\n%s:%d\n\n%s",
                $exception::class,
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine(),
                $exception->getTraceAsString(),
            );
        }

        if ($this->isApiRequest($request)) {
            return ApiResponse::error(
                'http_error',
                'Permintaan tidak dapat diproses. Silakan coba lagi.',
                500,
                $detail === null ? [] : ['detail' => $detail],
                $requestId,
            );
        }

        return $this->respond(
            $request,
            500,
            'Terjadi kesalahan',
            'Permintaan tidak dapat diproses. Silakan coba lagi.',
            [],
            $detail,
            $requestId,
        );
    }

    private function respondValidation(
        ServerRequestInterface $request,
        ValidationException $exception,
        string $requestId,
    ): ResponseInterface {
        if (!$this->wantsJson($request)) {
            return $this->respond($request, 422, 'Data tidak valid', $exception->getMessage(), [], null, $requestId);
        }

        return ApiResponse::error(
            'validation_failed',
            $exception->getMessage(),
            422,
            $exception->errors,
            $requestId,
        );
    }

    private function respondApi(
        ServerRequestInterface $request,
        ApiException $exception,
        string $requestId,
    ): ResponseInterface {
        if (!$this->wantsJson($request)) {
            return $this->respond(
                $request,
                $exception->status,
                $this->title($exception->status),
                $exception->getMessage(),
                $exception->headers,
                null,
                $requestId,
            );
        }

        return ApiResponse::error(
            $exception->errorCode,
            $exception->getMessage(),
            $exception->status,
            $exception->details,
            $requestId,
            $exception->headers,
        );
    }

    /**
     * @param array<string, string> $headers
     */
    private function respond(
        ServerRequestInterface $request,
        int $status,
        string $title,
        string $message,
        array $headers = [],
        ?string $detail = null,
        ?string $requestId = null,
    ): ResponseInterface {
        if ($requestId !== null) {
            $headers += [RequestId::HEADER => $requestId];
        }

        if ($this->wantsJson($request)) {
            $payload = ['error' => ['status' => $status, 'message' => $message]];

            if ($detail !== null) {
                $payload['error']['detail'] = $detail;
            }

            if ($requestId !== null) {
                $payload['error']['request_id'] = $requestId;
            }

            return Response::json($payload, $status, $headers);
        }

        return Response::html($this->page($status, $title, $message, $detail, $requestId), $status, $headers);
    }

    private function isApiRequest(ServerRequestInterface $request): bool
    {
        return str_starts_with($request->getUri()->getPath(), '/api/');
    }

    private function errorCode(int $status): string
    {
        return match ($status) {
            400 => 'bad_request',
            401 => 'unauthorized',
            403 => 'forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            409 => 'conflict',
            413 => 'payload_too_large',
            419 => 'session_expired',
            422 => 'validation_failed',
            429 => 'too_many_requests',
            default => 'http_error',
        };
    }

    private function wantsJson(ServerRequestInterface $request): bool
    {
        if (str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json')) {
            return true;
        }

        return str_starts_with($request->getUri()->getPath(), '/api/');
    }

    private function title(int $status): string
    {
        return match ($status) {
            404 => 'Halaman tidak ditemukan',
            405 => 'Metode tidak diizinkan',
            403 => 'Akses ditolak',
            419 => 'Sesi kedaluwarsa',
            429 => 'Terlalu banyak permintaan',
            default => 'Permintaan ditolak',
        };
    }

    private function page(int $status, string $title, string $message, ?string $detail, ?string $requestId = null): string
    {
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $detailBlock = '';

        if ($detail !== null) {
            $detailBlock = '<pre style="overflow:auto;background:#111;color:#eee;padding:1rem;border-radius:.5rem">'
                . htmlspecialchars($detail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</pre>';
        }

        $codeBlock = '';

        if ($requestId !== null) {
            $codeBlock = '<p style="font-size:.875rem;color:#666">Kode: '
                . htmlspecialchars($requestId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</p>';
        }

        return <<<HTML
            <!doctype html>
            <html lang="id">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title>{$status} — {$safeTitle}</title>
            </head>
            <body style="font-family:system-ui,sans-serif;max-width:44rem;margin:4rem auto;padding:0 1.5rem;line-height:1.6">
                <p style="font-size:.875rem;letter-spacing:.08em;text-transform:uppercase;color:#666">SmileCore</p>
                <h1 style="font-size:2rem;margin:.25rem 0">{$status} — {$safeTitle}</h1>
                <p>{$safeMessage}</p>
                {$codeBlock}
                {$detailBlock}
            </body>
            </html>
            HTML;
    }
}
