<?php

declare(strict_types=1);

namespace SmileCore\Api;

use SmileCore\Http\Exception\HttpException;

/**
 * An HTTP error with a stable machine-readable code for API clients.
 */
final class ApiException extends HttpException
{
    /**
     * @param array<string, mixed> $details
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        int $status = 400,
        public readonly array $details = [],
        array $headers = [],
    ) {
        parent::__construct($status, $message, $headers);
    }

    public static function invalidJson(string $message = 'Body request harus JSON yang valid.'): self
    {
        return new self('invalid_json', $message, 400);
    }

    public static function notFound(string $message = 'Resource tidak ditemukan.'): self
    {
        return new self('not_found', $message, 404);
    }

    public static function unauthorized(string $message = 'Autentikasi diperlukan.'): self
    {
        return new self('unauthorized', $message, 401, [], ['WWW-Authenticate' => 'Bearer']);
    }

    public static function forbidden(string $message = 'Anda tidak berhak mengakses resource ini.'): self
    {
        return new self('forbidden', $message, 403);
    }
}
