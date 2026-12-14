<?php

declare(strict_types=1);

namespace SmileCore\Notification;

final class DatabaseChannel implements NotificationChannel
{
    public function __construct(private readonly NotificationStore $store)
    {
    }

    public function name(): string
    {
        return 'database';
    }

    public function send(mixed $notifiable, Notification $notification): void
    {
        $this->store->create($notifiable, $notification, $notification->toArray($notifiable));
    }
}
