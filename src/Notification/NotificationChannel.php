<?php

declare(strict_types=1);

namespace SmileCore\Notification;

/**
 * A delivery channel. Implement this for a vendor (FCM, WhatsApp provider, Slack, ...) and
 * register it under `notification.channels.<name>.class`.
 */
interface NotificationChannel
{
    public function name(): string;

    public function send(mixed $notifiable, Notification $notification): void;
}
