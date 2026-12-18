<?php

declare(strict_types=1);

namespace SmileCore\Notification;

/**
 * One notification, delivered through the channels returned by `via()` (blueprint §36).
 *
 * A notification describes content only; a channel decides how to deliver it. `toArray()` is
 * the channel-neutral payload used by database notifications and webhooks.
 */
abstract class Notification
{
    /**
     * @return list<string> channel names configured in config/notification.php
     */
    abstract public function via(mixed $notifiable): array;

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        return [];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);
        $subject = isset($data['subject']) && is_string($data['subject']) ? $data['subject'] : static::class;
        $lines = [];

        if (isset($data['message']) && is_string($data['message'])) {
            $lines[] = $data['message'];
        }

        foreach ($data as $key => $value) {
            if (!is_string($key) || in_array($key, ['subject', 'message', 'action_text', 'action_url'], true)) {
                continue;
            }

            if (is_scalar($value)) {
                $lines[] = sprintf('%s: %s', ucfirst(str_replace('_', ' ', $key)), is_bool($value) ? ($value ? 'true' : 'false') : (string) $value);
            }
        }

        $actionText = isset($data['action_text']) && is_string($data['action_text']) ? $data['action_text'] : null;
        $actionUrl = isset($data['action_url']) && is_string($data['action_url']) ? $data['action_url'] : null;

        return new MailMessage($subject, $lines, $actionText, $actionUrl);
    }

    /**
     * @return array<string, mixed>
     */
    public function toWebhook(mixed $notifiable): array
    {
        return $this->toArray($notifiable);
    }

    /**
     * Isi pesan teks untuk channel WhatsApp.
     */
    public function toWhatsApp(mixed $notifiable): string
    {
        $data = $this->toArray($notifiable);
        $message = $data['message'] ?? $data['subject'] ?? '';

        return is_scalar($message) ? (string) $message : '';
    }

    /**
     * Judul, isi, dan data tambahan untuk channel FCM.
     *
     * @return array{title: string, body: string, data: array<string, string>}
     */
    public function toFcm(mixed $notifiable): array
    {
        $data = $this->toArray($notifiable);
        $title = $data['title'] ?? $data['subject'] ?? $this->type();
        $body = $data['message'] ?? '';
        $extra = [];

        foreach ($data as $key => $value) {
            if (!is_string($key) || in_array($key, ['title', 'subject', 'message', 'action_text', 'action_url'], true) || !is_scalar($value)) {
                continue;
            }

            $extra[$key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        return [
            'title' => is_scalar($title) ? (string) $title : $this->type(),
            'body' => is_scalar($body) ? (string) $body : '',
            'data' => $extra,
        ];
    }

    public function type(): string
    {
        return static::class;
    }
}
