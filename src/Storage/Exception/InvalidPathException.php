<?php

declare(strict_types=1);

namespace SmileCore\Storage\Exception;

use SmileCore\Exception\SmileException;

/**
 * A storage path was absolute, contained traversal segments, or used unsupported characters.
 */
final class InvalidPathException extends SmileException
{
    public static function forPath(string $path): self
    {
        return new self(sprintf(
            'Path storage tidak valid: "%s". Gunakan path relatif tanpa ".." atau segmen kosong.',
            $path,
        ));
    }
}
