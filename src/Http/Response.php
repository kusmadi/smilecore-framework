<?php

declare(strict_types=1);

namespace SmileCore\Http;

use GuzzleHttp\Psr7\Response as Psr7Response;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;

/**
 * Named constructors for the response types controllers need.
 *
 * All methods return PSR-7 responses, so anything that accepts PSR-7 works with them.
 */
final class Response
{
    /**
     * @param array<string, string> $headers
     */
    public static function html(string $body, int $status = 200, array $headers = []): ResponseInterface
    {
        return new Psr7Response($status, ['Content-Type' => 'text/html; charset=UTF-8'] + $headers, $body);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function text(string $body, int $status = 200, array $headers = []): ResponseInterface
    {
        return new Psr7Response($status, ['Content-Type' => 'text/plain; charset=UTF-8'] + $headers, $body);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function json(mixed $data, int $status = 200, array $headers = []): ResponseInterface
    {
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return new Psr7Response($status, ['Content-Type' => 'application/json; charset=UTF-8'] + $headers, $body);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function redirect(string $location, int $status = 302, array $headers = []): ResponseInterface
    {
        if ($status < 300 || $status > 399) {
            throw new \InvalidArgumentException(sprintf('Status redirect harus 3xx, mendapat %d.', $status));
        }

        return new Psr7Response($status, ['Location' => $location] + $headers);
    }

    public static function noContent(int $status = 204): ResponseInterface
    {
        return new Psr7Response($status);
    }

    /**
     * Serves a file from disk. `$downloadName` switches the response to an attachment.
     */
    public static function file(string $path, ?string $downloadName = null, ?string $contentType = null): ResponseInterface
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException(sprintf('File tidak dapat dibaca: %s', $path));
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new \RuntimeException(sprintf('File tidak dapat dibuka: %s', $path));
        }

        $stream = Utils::streamFor($handle);
        $headers = ['Content-Type' => $contentType ?? 'application/octet-stream'];
        $disposition = $downloadName === null ? 'inline' : 'attachment';

        if ($downloadName !== null) {
            $headers['Content-Disposition'] = sprintf(
                '%s; filename="%s"',
                $disposition,
                str_replace('"', '', $downloadName),
            );
        }

        return new Psr7Response(200, $headers, $stream);
    }
}
