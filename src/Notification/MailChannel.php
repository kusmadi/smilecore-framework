<?php

declare(strict_types=1);

namespace SmileCore\Notification;

final class MailChannel implements NotificationChannel
{
    public function __construct(private readonly Mailer $mailer)
    {
    }

    public function name(): string
    {
        return 'mail';
    }

    public function send(mixed $notifiable, Notification $notification): void
    {
        $this->mailer->send(NotificationTarget::email($notifiable), $notification->toMail($notifiable));
    }
}
