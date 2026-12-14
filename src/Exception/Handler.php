<?php

declare(strict_types=1);

namespace SmileCore\Exception;

use Throwable;

/**
 * Renders and reports uncaught throwables.
 *
 * Debug output is only produced when constructed with `$debug = true`; callers pass
 * `Application::debug()`, which is always false in production. Non-debug output never
 * contains exception messages, file paths, or traces.
 */
final class Handler
{
    public function __construct(
        private readonly bool $debug = false,
        private readonly ?string $logFile = null,
    ) {
    }

    public function register(): void
    {
        set_exception_handler(function (Throwable $throwable): void {
            $this->report($throwable);

            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, $this->render($throwable) . PHP_EOL);

                return;
            }

            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/plain; charset=UTF-8');
            }

            echo $this->render($throwable);
        });
    }

    public function render(Throwable $throwable): string
    {
        if (!$this->debug) {
            return sprintf(
                "SmileCore — terjadi kesalahan internal.\nKode: %s\nSilakan hubungi administrator dan sertakan waktu kejadian ini.",
                gmdate('Ymd\THis\Z'),
            );
        }

        return sprintf(
            "SmileCore — kesalahan\nKelas: %s\nPesan: %s\nLokasi: %s:%d\n\nTrace:\n%s",
            $throwable::class,
            $throwable->getMessage(),
            $throwable->getFile(),
            $throwable->getLine(),
            $throwable->getTraceAsString(),
        );
    }

    /**
     * Append the throwable to the error log, tagged with the request id and the visitor
     * address when available so a user-facing error code can be matched to its log entry
     * (blueprint §39). Pass `ClientIp::from($request)`: behind a trusted proxy the peer
     * address is the proxy, not the visitor.
     */
    public function report(Throwable $throwable, ?string $requestId = null, ?string $clientIp = null): void
    {
        if ($this->logFile === null) {
            return;
        }

        $directory = dirname($this->logFile);

        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $line = sprintf(
            "[%s]%s%s %s: %s in %s:%d\n%s\n\n",
            gmdate('Y-m-d H:i:s'),
            $requestId === null ? '' : ' request_id=' . $requestId,
            $clientIp === null ? '' : ' ip=' . $this->safeIp($clientIp),
            $throwable::class,
            $throwable->getMessage(),
            $throwable->getFile(),
            $throwable->getLine(),
            $throwable->getTraceAsString(),
        );

        @file_put_contents($this->logFile, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * A request header must not be able to break the log line. Keep a valid IP, otherwise
     * record `unknown` so the entry still says that an address was expected.
     */
    private function safeIp(string $clientIp): string
    {
        $clientIp = trim($clientIp);

        return filter_var($clientIp, FILTER_VALIDATE_IP) === false ? 'unknown' : $clientIp;
    }
}
