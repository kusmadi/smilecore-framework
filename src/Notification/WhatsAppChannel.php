<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;

/**
 * Mengirim pesan teks WhatsApp Cloud API (Meta) memakai token Bearer dari config.
 */
final class WhatsAppChannel implements NotificationChannel
{
    public function __construct(
        private readonly WebhookSender $sender,
        private readonly string $phoneNumberId,
        private readonly string $token,
        private readonly string $apiVersion = 'v20.0',
    ) {
    }

    public function name(): string
    {
        return 'whatsapp';
    }

    public function send(mixed $notifiable, Notification $notification): void
    {
        if ($this->phoneNumberId === '' || $this->token === '') {
            throw new ConfigurationException(
                'Channel whatsapp membutuhkan phone_number_id dan token di config/notification.php.',
            );
        }

        $to = $this->recipient($notifiable);
        $text = trim($notification->toWhatsApp($notifiable));

        if ($text === '') {
            throw new ConfigurationException('Notifikasi WhatsApp tidak memiliki isi pesan.');
        }

        $body = json_encode([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $text],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            rawurlencode($this->apiVersion),
            rawurlencode($this->phoneNumberId),
        );
        $status = $this->sender->post($url, $body, [
            'Authorization' => 'Bearer ' . $this->token,
            'User-Agent' => 'SmileCore-WhatsApp/1.0',
        ]);

        if ($status < 200 || $status >= 300) {
            throw new SmileException(sprintf('WhatsApp menolak notifikasi (HTTP %d).', $status));
        }
    }

    private function recipient(mixed $notifiable): string
    {
        $route = NotificationTarget::route($notifiable, 'whatsapp');

        if (is_array($route)) {
            $route = $route['to'] ?? $route['phone'] ?? null;
        }

        if (!is_string($route) || trim($route) === '') {
            throw new ConfigurationException('Penerima tidak memiliki nomor WhatsApp. Implementasikan routeNotificationFor("whatsapp").');
        }

        $digits = (string) preg_replace('/[^0-9]/', '', $route);

        if ($digits === '') {
            throw new ConfigurationException('Nomor WhatsApp penerima tidak valid.');
        }

        return $digits;
    }
}
