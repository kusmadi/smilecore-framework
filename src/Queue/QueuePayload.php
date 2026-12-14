<?php

declare(strict_types=1);

namespace SmileCore\Queue;

use SmileCore\Exception\SmileException;
use Throwable;

/**
 * Serializes a job for storage. Base64 keeps binary-safe payloads inside TEXT columns.
 */
final class QueuePayload
{
    public static function encode(Job $job): string
    {
        try {
            return base64_encode(serialize($job));
        } catch (Throwable $exception) {
            throw new SmileException(sprintf(
                'Job "%s" tidak dapat diserialisasi. Simpan data sederhana dan resolve service di handle().',
                $job::class,
            ), 0, $exception);
        }
    }
}
