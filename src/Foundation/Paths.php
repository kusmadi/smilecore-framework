<?php

declare(strict_types=1);

namespace SmileCore\Foundation;

use SmileCore\Exception\ConfigurationException;

/**
 * Resolves application paths from one base directory.
 *
 * Every path is built from the base path; nothing reads the current working directory, so
 * behaviour is identical under CLI, PHP-FPM, and cron.
 */
final class Paths
{
    private function __construct(private readonly string $base)
    {
    }

    public static function fromBasePath(string $basePath): self
    {
        $resolved = realpath($basePath);

        if ($resolved === false || !is_dir($resolved)) {
            throw new ConfigurationException(sprintf('Base path "%s" bukan direktori yang valid.', $basePath));
        }

        return new self(rtrim($resolved, DIRECTORY_SEPARATOR));
    }

    public function base(string ...$segments): string
    {
        return $this->join($this->base, $segments);
    }

    public function config(string ...$segments): string
    {
        return $this->join($this->base('config'), $segments);
    }

    public function public(string ...$segments): string
    {
        return $this->join($this->base('public'), $segments);
    }

    public function resources(string ...$segments): string
    {
        return $this->join($this->base('resources'), $segments);
    }

    public function storage(string ...$segments): string
    {
        return $this->join($this->base('storage'), $segments);
    }

    public function database(string ...$segments): string
    {
        return $this->join($this->base('database'), $segments);
    }

    public function bootstrap(string ...$segments): string
    {
        return $this->join($this->base('bootstrap'), $segments);
    }

    public function cache(string ...$segments): string
    {
        return $this->join($this->bootstrap('cache'), $segments);
    }

    public function logs(): string
    {
        return $this->storage('logs');
    }

    /**
     * @param array<array-key, string> $segments
     */
    private function join(string $root, array $segments): string
    {
        foreach ($segments as $segment) {
            if (str_contains($segment, '..')) {
                throw new ConfigurationException(sprintf('Segmen path "%s" tidak boleh mengandung "..".', $segment));
            }

            $root .= DIRECTORY_SEPARATOR . trim($segment, DIRECTORY_SEPARATOR);
        }

        return $root;
    }
}
