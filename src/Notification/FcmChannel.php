<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;

/**
 * Mengirim notifikasi Firebase Cloud Messaging lewat HTTP v1.
 */
final class FcmChannel implements NotificationChannel
{
    public function __construct(private readonly FcmSender $sender)
    {
    }

    public function name(): string
    {
        return 'fcm';
    }

    public function send(mixed $notifiable, Notification $notification): void
    {
        $token = $this->token($notifiable);
        $payload = $notification->toFcm($notifiable);
        $message = [
            'token' => $token,
            'notification' => [
                'title' => $payload['title'],
                'body' => $payload['body'],
            ],
        ];

        if ($payload['data'] !== []) {
            $message['data'] = $payload['data'];
        }

        $status = $this->sender->send($message);

        if ($status < 200 || $status >= 300) {
            throw new SmileException(sprintf('FCM menolak notifikasi (HTTP %d).', $status));
        }
    }

    private function token(mixed $notifiable): string
    {
        $route = NotificationTarget::route($notifiable, 'fcm');

        if (is_string($route) && trim($route) !== '') {
            return trim($route);
        }

        if (is_array($route) && isset($route['token']) && is_string($route['token']) && trim($route['token']) !== '') {
            return trim($route['token']);
        }

        throw new ConfigurationException('Penerima tidak memiliki token FCM. Implementasikan routeNotificationFor("fcm").');
    }
}
