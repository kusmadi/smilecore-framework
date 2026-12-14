<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;

/**
 * Delivers a JSON POST with an optional HMAC-SHA256 signature.
 *
 * The destination comes from `routeNotificationFor('webhook')`; the secret comes from
 * `notification.channels.webhook.secret`, so receivers can reject forged calls.
 */
final class WebhookChannel implements NotificationChannel
{
    public function __construct(
        private readonly WebhookSender $sender,
        private readonly string $secret = '',
    ) {
    }

    public function name(): string
    {
        return 'webhook';
    }

    public function send(mixed $notifiable, Notification $notification): void
    {
        $url = $this->url($notifiable);
        $timestamp = time();
        $body = json_encode([
            'type' => $notification->type(),
            'timestamp' => $timestamp,
            'data' => $notification->toWebhook($notifiable),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $headers = [
            'User-Agent' => 'SmileCore-Webhook/1.0',
            'X-Smile-Notification' => $notification->type(),
        ];

        if ($this->secret !== '') {
            $headers['X-Smile-Signature'] = sprintf(
                't=%d,v1=%s',
                $timestamp,
                hash_hmac('sha256', $timestamp . '.' . $body, $this->secret),
            );
        }

        $status = $this->sender->post($url, $body, $headers);

        if ($status < 200 || $status >= 300) {
            throw new SmileException(sprintf('Webhook menolak notifikasi (HTTP %d).', $status));
        }
    }

    private function url(mixed $notifiable): string
    {
        $route = NotificationTarget::route($notifiable, 'webhook');

        if (is_string($route) && $route !== '') {
            return $route;
        }

        if (is_array($route) && isset($route['url']) && is_string($route['url']) && $route['url'] !== '') {
            return $route['url'];
        }

        throw new ConfigurationException('Penerima tidak memiliki URL webhook. Implementasikan routeNotificationFor("webhook").');
    }
}
