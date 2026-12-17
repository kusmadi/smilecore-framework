<?php

declare(strict_types=1);

namespace SmileCore\Storage\Exception;

use SmileCore\Http\Exception\HttpException;

/**
 * An upload failed validation. Rendered as 422 by the HTTP kernel.
 *
 * Messages are intentionally generic: they never echo the client filename or detected type
 * details that an attacker could use to probe the allowlist.
 */
final class InvalidUploadException extends HttpException
{
    public static function failed(): self
    {
        return new self(422, 'Upload gagal. Silakan coba lagi.');
    }

    public static function tooLarge(int $maxBytes): self
    {
        return new self(422, sprintf('Ukuran file melebihi batas %s.', self::humanBytes($maxBytes)));
    }

    public static function empty(): self
    {
        return new self(422, 'File kosong tidak dapat diunggah.');
    }

    public static function typeNotAllowed(): self
    {
        return new self(422, 'Tipe file tidak diizinkan.');
    }

    public static function invalidImage(): self
    {
        return new self(422, 'File gambar tidak valid.');
    }

    public static function imageProcessingUnavailable(): self
    {
        return new self(422, 'Pemrosesan gambar tidak tersedia di server.');
    }

    public static function virusDetected(): self
    {
        return new self(422, 'File ditolak oleh pemindaian antivirus.');
    }

    private static function humanBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return sprintf('%.1f MB', $bytes / 1048576);
        }

        return sprintf('%.0f KB', max(1, $bytes) / 1024);
    }
}
