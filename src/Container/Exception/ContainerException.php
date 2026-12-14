<?php

declare(strict_types=1);

namespace SmileCore\Container\Exception;

use Psr\Container\ContainerExceptionInterface;
use SmileCore\Exception\SmileException;

final class ContainerException extends SmileException implements ContainerExceptionInterface
{
    public static function cannotResolve(string $id, string $reason): self
    {
        return new self(sprintf('Tidak dapat me-resolve "%s": %s', $id, $reason));
    }

    public static function circularDependency(string $id): self
    {
        return new self(sprintf('Dependensi melingkar terdeteksi saat me-resolve "%s".', $id));
    }
}
