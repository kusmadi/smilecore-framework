<?php

declare(strict_types=1);

namespace SmileCore\Storage;

/**
 * Metadata of a file that was accepted and written to a disk.
 */
final class StoredFile
{
    public function __construct(
        public readonly string $path,
        public readonly string $disk,
        public readonly string $mimeType,
        public readonly int $size,
        public readonly string $originalName,
    ) {
    }

    public function url(StorageManager $storage): ?string
    {
        return $storage->disk($this->disk)->url($this->path);
    }

    /**
     * @return array{path: string, disk: string, mime_type: string, size: int, original_name: string}
     */
    public function toArray(): array
    {
        return [
            'path' => $this->path,
            'disk' => $this->disk,
            'mime_type' => $this->mimeType,
            'size' => $this->size,
            'original_name' => $this->originalName,
        ];
    }
}
