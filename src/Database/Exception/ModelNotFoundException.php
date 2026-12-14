<?php

declare(strict_types=1);

namespace SmileCore\Database\Exception;

use SmileCore\Exception\SmileException;

final class ModelNotFoundException extends SmileException
{
    /**
     * @param class-string $model
     */
    public static function forId(string $model, mixed $id): self
    {
        return new self(sprintf('%s dengan id %s tidak ditemukan.', $model, is_scalar($id) ? (string) $id : get_debug_type($id)));
    }
}
