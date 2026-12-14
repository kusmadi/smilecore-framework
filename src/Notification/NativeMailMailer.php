<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use SmileCore\Exception\SmileException;

/**
 * Uses PHP's `mail()`, which shared hosting usually routes to a local MTA.
 *
 * It is intentionally the only built-in "real" transport: SMTP credentials and provider APIs
 * belong to the application or an adapter package, not to the framework core.
 */
final class NativeMailMailer implements Mailer
{
    public function __construct(
        private readonly string $from,
        private readonly string $fromName = '',
    ) {
        if (filter_var($this->from, FILTER_VALIDATE_EMAIL) === false) {
            throw new SmileException(sprintf('notification.mail.from tidak valid: "%s".', $this->from));
        }
    }

    public function send(string $to, MailMessage $message): void
    {
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new SmileException(sprintf('Alamat email tujuan tidak valid: "%s".', $to));
        }

        $subject = str_replace(["\r", "\n"], ' ', $message->subject);
        $from = $this->fromName === ''
            ? $this->from
            : sprintf('%s <%s>', str_replace(['"', "\r", "\n"], '', $this->fromName), $this->from);

        $headers = [
            'From: ' . $from,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];

        if (@mail($to, $subject, $message->body(), implode("\r\n", $headers)) !== true) {
            throw new SmileException(sprintf('mail() gagal mengirim pesan ke %s. Periksa konfigurasi MTA server.', $to));
        }
    }
}
