<?php

declare(strict_types=1);

namespace SmileCore\Env;

use Dotenv\Dotenv;
use SmileCore\Exception\ConfigurationException;

/**
 * Reads environment variables from the process, optionally bootstrapped from a `.env` file.
 *
 * `load()` is immutable: variables already present in the process environment are never
 * overwritten, so real deployment variables always win over the file.
 */
final class Env
{
    /**
     * @param (callable(string): (string|false))|null $reader
     */
    public function __construct(private $reader = null)
    {
    }

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            return;
        }

        Dotenv::createImmutable(dirname($file), basename($file))->safeLoad();
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $value = $this->read($key);

        if ($value === null || $value === '') {
            return $default;
        }

        return $value;
    }

    public function string(string $key, string $default = ''): string
    {
        return $this->get($key) ?? $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        if ($value === null) {
            return $default;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        return $parsed ?? $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key);

        return $value !== null && is_numeric($value) ? (int) $value : $default;
    }

    public function required(string $key): string
    {
        $value = $this->get($key);

        if ($value === null) {
            throw new ConfigurationException(sprintf('Environment variable "%s" wajib diisi.', $key));
        }

        return $value;
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    private function read(string $key): ?string
    {
        if ($this->reader !== null) {
            $value = ($this->reader)($key);

            return $value === false || $value === null || $value === '' ? null : (string) $value;
        }

        foreach ([$_ENV, $_SERVER] as $source) {
            if (isset($source[$key]) && is_scalar($source[$key])) {
                return (string) $source[$key];
            }
        }

        $value = getenv($key);

        return $value === false || $value === '' ? null : $value;
    }
}
