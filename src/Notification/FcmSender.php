<?php

declare(strict_types=1);

namespace SmileCore\Notification;

/**
 * Batas pengiriman pesan FCM HTTP v1 agar test tidak memerlukan jaringan.
 */
interface FcmSender
{
    /**
     * @param array<string, mixed> $message objek `message` Firebase (token, notification, data)
     *
     * @return int HTTP status code
     */
    public function send(array $message): int;
}
