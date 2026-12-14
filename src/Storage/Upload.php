<?php

declare(strict_types=1);

namespace SmileCore\Storage;

use Psr\Http\Message\UploadedFileInterface;
use SmileCore\Storage\Exception\InvalidUploadException;

/**
 * Validates and stores uploads (blueprint §30 no. 11–13, no. 20).
 *
 * The client-supplied filename and MIME type are never trusted: the type comes from
 * `finfo_buffer()`, the extension is chosen from the detected type, and the stored name is
 * random. Files are written through {@see Disk}, which rejects traversal attempts.
 */
final class Upload
{
    /**
     * @var array<string, string>
     */
    public const DEFAULT_MIME_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'application/pdf' => 'pdf',
    ];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly StorageManager $storage,
        private readonly array $config = [],
    ) {
    }

    public function store(UploadedFileInterface $file, ?string $directory = null, ?string $disk = null): StoredFile
    {
        $error = $file->getError();

        if ($error === UPLOAD_ERR_NO_FILE) {
            throw InvalidUploadException::empty();
        }

        if ($error !== UPLOAD_ERR_OK) {
            throw InvalidUploadException::failed();
        }

        $stream = $file->getStream();

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $contents = $stream->getContents();
        $size = strlen($contents);

        if ($size === 0) {
            throw InvalidUploadException::empty();
        }

        $maxBytes = $this->maxBytes();

        if ($size > $maxBytes) {
            throw InvalidUploadException::tooLarge($maxBytes);
        }

        $mime = $this->detectMime($contents);
        $extension = $this->extensionFor($mime);

        $this->assertImageIsSafe($contents, $mime);

        $target = $this->storage->disk($disk);
        $folder = trim($directory ?? (string) ($this->config['directory'] ?? 'uploads'), '/');
        $relative = $folder . '/' . gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . $extension;

        $target->put($relative, $contents);

        return new StoredFile(
            $relative,
            $target->name(),
            $mime,
            $size,
            $this->originalName($file),
        );
    }

    private function maxBytes(): int
    {
        $configured = $this->config['max_bytes'] ?? 5 * 1024 * 1024;

        return is_numeric($configured) ? max(1, (int) $configured) : 5 * 1024 * 1024;
    }

    private function detectMime(string $contents): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->buffer($contents);

        return is_string($detected) ? strtolower($detected) : 'application/octet-stream';
    }

    private function extensionFor(string $mime): string
    {
        /** @var array<string, mixed> $map */
        $map = is_array($this->config['mime'] ?? null) ? $this->config['mime'] : self::DEFAULT_MIME_MAP;
        $extension = $map[$mime] ?? null;

        if (is_string($extension) && preg_match('/^[a-z0-9]{1,8}$/', $extension) === 1) {
            return $extension;
        }

        throw InvalidUploadException::typeNotAllowed();
    }

    private function assertImageIsSafe(string $contents, string $mime): void
    {
        if (!str_starts_with($mime, 'image/')) {
            return;
        }

        $info = @getimagesizefromstring($contents);

        if ($info === false || $info[0] <= 0 || $info[1] <= 0) {
            throw InvalidUploadException::invalidImage();
        }

        $maxPixels = $this->config['max_image_pixels'] ?? 40_000_000;

        if (is_numeric($maxPixels) && $info[0] * $info[1] > (int) $maxPixels) {
            throw InvalidUploadException::invalidImage();
        }
    }

    private function originalName(UploadedFileInterface $file): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientFilename() ?? ''));
        $name = preg_replace('/[^\p{L}\p{N}._\- ]+/u', '', $name) ?? '';
        $name = trim($name);

        return $name === '' ? 'upload' : mb_substr($name, 0, 200);
    }
}
