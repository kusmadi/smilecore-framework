<?php

declare(strict_types=1);

namespace SmileCore\Container\Exception;

use Psr\Container\NotFoundExceptionInterface;
use SmileCore\Exception\SmileException;

final class NotFoundException extends SmileException implements NotFoundExceptionInterface
{
    public static function forId(string $id): self
    {
        return new self(sprintf('Entri container "%s" tidak ditemukan.', $id));
    }
}
