<?php

declare(strict_types=1);

namespace SmileCore\Storage;

use SmileCore\Exception\ConfigurationException;

/**
 * Resolves configured disks from `config/storage.php`. Roots are relative to the project, so
 * a deployment never depends on the current working directory.
 */
final class StorageManager
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        private readonly string $basePath,
    ) {
    }

    public function disk(?string $name = null): Disk
    {
        $name ??= $this->defaultDisk();
        /** @var array<string, mixed> $disks */
        $disks = is_array($this->config['disks'] ?? null) ? $this->config['disks'] : [];
        $disk = $disks[$name] ?? null;

        if (!is_array($disk)) {
            throw new ConfigurationException(sprintf('Disk storage "%s" tidak terdefinisi di config/storage.php.', $name));
        }

        $driver = $disk['driver'] ?? 'local';
        $prefix = $disk['url'] ?? null;
        $urlPrefix = is_string($prefix) && $prefix !== '' ? $prefix : null;

        if ($driver === 's3') {
            return new S3Disk($disk, $name, $urlPrefix);
        }

        if ($driver !== 'local') {
            throw new ConfigurationException(sprintf(
                'Driver storage "%s" belum didukung. Gunakan "local" atau "s3".',
                is_scalar($driver) ? (string) $driver : get_debug_type($driver),
            ));
        }

        $root = $disk['root'] ?? 'storage/app';

        if (!is_string($root) || $root === '' || str_contains($root, '..')) {
            throw new ConfigurationException(sprintf('storage.disks.%s.root harus path relatif di dalam proyek.', $name));
        }

        return new Disk(
            $this->absolute($root),
            $name,
            $urlPrefix,
        );
    }

    public function defaultDisk(): string
    {
        $default = $this->config['default'] ?? 'private';

        return is_string($default) && $default !== '' ? $default : 'private';
    }

    private function absolute(string $path): string
    {
        return str_starts_with($path, '/')
            ? rtrim($path, '/')
            : rtrim($this->basePath, '/') . '/' . trim($path, '/');
    }
}
