<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use SmileCore\Exception\SmileException;

/**
 * Writes mail to a log file instead of sending it. The default on a fresh project: nothing
 * leaves the server until a real transport is configured.
 */
final class LogMailer implements Mailer
{
    public function __construct(private readonly string $path)
    {
    }

    public function send(string $to, MailMessage $message): void
    {
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new SmileException(sprintf('Alamat email tujuan tidak valid: "%s".', $to));
        }

        $directory = dirname($this->path);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new SmileException(sprintf('Direktori log mail tidak dapat dibuat: %s', $directory));
        }

        $entry = sprintf(
            "[%s] to=%s subject=%s\n%s\n\n",
            gmdate('Y-m-d H:i:s'),
            $to,
            str_replace(["\r", "\n"], ' ', $message->subject),
            $message->body(),
        );

        if (@file_put_contents($this->path, $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new SmileException(sprintf('Log mail tidak dapat ditulis: %s', $this->path));
        }
    }
}
