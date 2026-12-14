<?php

declare(strict_types=1);

namespace SmileCore\Http\Exception;

use SmileCore\Exception\SmileException;
use Throwable;

/**
 * An exception that maps to an HTTP status code and optional response headers.
 */
class HttpException extends SmileException
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }
}
