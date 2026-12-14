<?php

declare(strict_types=1);

namespace SmileCore\Api;

use Psr\Http\Message\ResponseInterface;
use SmileCore\Database\Pagination\Paginator;
use SmileCore\Http\Response;

/**
 * Response shapes for `/api/v1` (blueprint §40).
 *
 * Success: `{"data": ...}` with optional `meta`. Error: `{"error": {"code", "message",
 * "details", "request_id"}}`, produced here and by ExceptionRenderer.
 */
final class ApiResponse
{
    /**
     * @param array<string, mixed> $meta
     * @param array<string, string> $headers
     */
    public static function data(mixed $data, int $status = 200, array $meta = [], array $headers = []): ResponseInterface
    {
        $payload = ['data' => $data];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return Response::json($payload, $status, $headers + ['X-Content-Type-Options' => 'nosniff']);
    }

    public static function created(mixed $data, ?string $location = null): ResponseInterface
    {
        $headers = [];

        if ($location !== null && $location !== '') {
            $headers['Location'] = $location;
        }

        return self::data($data, 201, [], $headers);
    }

    public static function noContent(): ResponseInterface
    {
        return Response::noContent();
    }

    /**
     * @param Paginator<mixed> $page
     * @param callable(mixed): mixed $transform
     * @param array<string, mixed> $meta
     */
    public static function paginated(Paginator $page, callable $transform, array $meta = []): ResponseInterface
    {
        $items = array_map($transform, $page->items());

        return self::data($items, 200, array_replace(['pagination' => self::pagination($page)], $meta));
    }

    /**
     * @param Paginator<mixed> $page
     *
     * @return array{current_page: int, per_page: int, total: int, last_page: int, from: int, to: int}
     */
    public static function pagination(Paginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
            'from' => $page->from(),
            'to' => $page->to(),
        ];
    }

    /**
     * @param array<string, mixed> $details
     * @param array<string, string> $headers
     */
    public static function error(
        string $code,
        string $message,
        int $status = 400,
        array $details = [],
        ?string $requestId = null,
        array $headers = [],
    ): ResponseInterface {
        $error = ['code' => $code, 'message' => $message];

        if ($details !== []) {
            $error['details'] = $details;
        }

        if ($requestId !== null && $requestId !== '') {
            $error['request_id'] = $requestId;
            $headers += ['X-Request-ID' => $requestId];
        }

        return Response::json(['error' => $error], $status, $headers + ['X-Content-Type-Options' => 'nosniff']);
    }
}
