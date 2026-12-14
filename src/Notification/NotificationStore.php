<?php

declare(strict_types=1);

namespace SmileCore\Notification;

/**
 * Persistence boundary for in-app notifications.
 */
interface NotificationStore
{
    /**
     * @param array<string, mixed> $data
     *
     * @return string the stored notification id
     */
    public function create(mixed $notifiable, Notification $notification, array $data): string;
}
