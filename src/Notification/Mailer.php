<?php

declare(strict_types=1);

namespace SmileCore\Notification;

/**
 * Email transport boundary. Implement this to plug in SMTP, an API provider, or a test double.
 */
interface Mailer
{
    public function send(string $to, MailMessage $message): void;
}
