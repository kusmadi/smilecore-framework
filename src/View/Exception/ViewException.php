<?php

declare(strict_types=1);

namespace SmileCore\View\Exception;

use SmileCore\Exception\SmileException;

final class ViewException extends SmileException
{
    public static function notFound(string $view, string $path): self
    {
        return new self(sprintf('View "%s" tidak ditemukan (dicari di %s).', $view, $path));
    }

    public static function invalidName(string $view): self
    {
        return new self(sprintf('Nama view tidak valid: "%s".', $view));
    }

    public static function unsupportedValue(string $helper, string $type): self
    {
        return new self(sprintf('%s() hanya menerima skalar atau Stringable, mendapat %s.', $helper, $type));
    }
}
