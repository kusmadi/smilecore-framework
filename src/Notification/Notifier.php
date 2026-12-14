<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use SmileCore\Exception\ConfigurationException;

/**
 * Sends one notification through every channel it declares.
 *
 * Delivery is synchronous: a channel failure throws, so a caller can decide whether to retry
 * from a queued job.
 */
final class Notifier
{
    public function __construct(private readonly NotificationManager $channels)
    {
    }

    /**
     * @return list<string> channel names that accepted the notification
     */
    public function send(mixed $notifiable, Notification $notification): array
    {
        $sent = [];

        foreach ($notification->via($notifiable) as $name) {
            if (!is_string($name) || $name === '') {
                throw new ConfigurationException('Notification::via() harus mengembalikan daftar nama channel.');
            }

            $this->channels->channel($name)->send($notifiable, $notification);
            $sent[] = $name;
        }

        return $sent;
    }

    public function channel(string $name): NotificationChannel
    {
        return $this->channels->channel($name);
    }
}
