<?php

declare(strict_types=1);

namespace SmileCore\Api;

use Psr\Http\Message\ServerRequestInterface;

/**
 * JSON body and version helpers for API controllers.
 */
final class ApiRequest
{
    public const VERSION_ATTRIBUTE = '__smile_api_version';

    public static function version(ServerRequestInterface $request): string
    {
        $version = $request->getAttribute(self::VERSION_ATTRIBUTE);

        return is_string($version) && $version !== '' ? $version : '';
    }

    /**
     * Decodes a JSON body. Accepts `{}`, arrays, and an empty body; anything else is a 400.
     *
     * @return array<string, mixed>
     */
    public static function json(ServerRequestInterface $request): array
    {
        $raw = (string) $request->getBody();

        if (trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw ApiException::invalidJson('JSON tidak valid: ' . json_last_error_msg() . '.');
        }

        if (!is_array($decoded)) {
            throw ApiException::invalidJson('Body JSON harus berupa objek atau array.');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
