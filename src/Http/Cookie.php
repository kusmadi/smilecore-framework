<?php

declare(strict_types=1);

namespace SmileCore\Http;

use InvalidArgumentException;

/**
 * An outgoing cookie. Defaults are the secure ones: HttpOnly, Lax, path `/`.
 */
final class Cookie
{
    public function __construct(
        public readonly string $name,
        public readonly string $value,
        public readonly int $expires = 0,
        public readonly string $path = '/',
        public readonly string $domain = '',
        public readonly bool $secure = false,
        public readonly bool $httpOnly = true,
        public readonly string $sameSite = 'Lax',
    ) {
        if ($name === '' || preg_match('/[=;\s,]/', $name) === 1) {
            throw new InvalidArgumentException(sprintf('Nama cookie tidak valid: "%s".', $name));
        }

        if (!in_array($sameSite, ['Lax', 'Strict', 'None'], true)) {
            throw new InvalidArgumentException(sprintf('SameSite harus Lax, Strict, atau None; mendapat "%s".', $sameSite));
        }

        if ($sameSite === 'None' && !$secure) {
            throw new InvalidArgumentException('SameSite=None membutuhkan atribut Secure.');
        }
    }

    public function toHeader(): string
    {
        $parts = [sprintf('%s=%s', $this->name, rawurlencode($this->value))];

        if ($this->expires !== 0) {
            $parts[] = 'Expires=' . gmdate('D, d M Y H:i:s \G\M\T', $this->expires);
            $parts[] = 'Max-Age=' . max(0, $this->expires - time());
        }

        $parts[] = 'Path=' . $this->path;

        if ($this->domain !== '') {
            $parts[] = 'Domain=' . $this->domain;
        }

        if ($this->secure) {
            $parts[] = 'Secure';
        }

        if ($this->httpOnly) {
            $parts[] = 'HttpOnly';
        }

        $parts[] = 'SameSite=' . $this->sameSite;

        return implode('; ', $parts);
    }
}
