<?php

declare(strict_types=1);

namespace SmileCore\Storage;

use SmileCore\Storage\Exception\InvalidPathException;

/**
 * One local storage root (blueprint §32: private, public, and temporary storage).
 *
 * Every path is relative to the root and validated segment by segment, so `..`, absolute
 * paths, backslashes, null bytes, and stream wrappers can never address a file outside it.
 */
final class Disk
{
    public function __construct(
        private readonly string $root,
        private readonly string $name = 'local',
        private readonly ?string $urlPrefix = null,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * Absolute filesystem path for a validated relative path.
     */
    public function path(string $path): string
    {
        $relative = $this->normalize($path);

        return rtrim($this->root, '/') . '/' . $relative;
    }

    public function put(string $path, string $contents): string
    {
        $relative = $this->normalize($path);
        $absolute = $this->path($relative);
        $directory = dirname($absolute);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new InvalidPathException(sprintf('Direktori storage "%s" tidak dapat dibuat.', $directory));
        }

        if (@file_put_contents($absolute, $contents, LOCK_EX) === false) {
            throw new InvalidPathException(sprintf('File storage "%s" tidak dapat ditulis.', $relative));
        }

        @chmod($absolute, 0640);

        return $relative;
    }

    public function read(string $path): ?string
    {
        $absolute = $this->path($path);

        if (!is_file($absolute) || !is_readable($absolute)) {
            return null;
        }

        $contents = @file_get_contents($absolute);

        return is_string($contents) ? $contents : null;
    }

    public function exists(string $path): bool
    {
        return is_file($this->path($path));
    }

    public function delete(string $path): bool
    {
        $absolute = $this->path($path);

        return is_file($absolute) && @unlink($absolute);
    }

    public function size(string $path): ?int
    {
        $absolute = $this->path($path);

        if (!is_file($absolute)) {
            return null;
        }

        $size = @filesize($absolute);

        return is_int($size) ? $size : null;
    }

    /**
     * Public URL for a stored file, or null for private disks.
     */
    public function url(string $path): ?string
    {
        if ($this->urlPrefix === null || $this->urlPrefix === '') {
            return null;
        }

        return rtrim($this->urlPrefix, '/') . '/' . $this->normalize($path);
    }

    private function normalize(string $path): string
    {
        if (str_contains($path, "\0")
            || str_contains($path, '\\')
            || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:/', $path) === 1) {
            throw InvalidPathException::forPath($path);
        }

        $relative = trim($path, '/');

        if ($relative === '' || preg_match('/^[A-Za-z0-9._\-\/]+$/', $relative) !== 1) {
            throw InvalidPathException::forPath($path);
        }

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw InvalidPathException::forPath($path);
            }
        }

        return $relative;
    }
}
