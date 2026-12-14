<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use SmileCore\Exception\ConfigurationException;

/**
 * Resolves a recipient for a channel.
 *
 * A notifiable object may implement `routeNotificationFor(string $channel)` to choose the
 * destination per channel. Without it, mail falls back to an `email` attribute and database
 * notifications fall back to the object's `getKey()`.
 */
final class NotificationTarget
{
    public static function route(mixed $notifiable, string $channel): mixed
    {
        if (!is_object($notifiable) || !method_exists($notifiable, 'routeNotificationFor')) {
            return null;
        }

        /** @var callable(string): mixed $callback */
        $callback = [$notifiable, 'routeNotificationFor'];

        return $callback($channel);
    }

    public static function email(mixed $notifiable): string
    {
        return self::emailFrom($notifiable, 'mail');
    }

    /**
     * @return array{type: string, id: string}
     */
    public static function identifier(mixed $notifiable): array
    {
        if (is_array($notifiable)) {
            $id = $notifiable['id'] ?? null;
            $type = $notifiable['type'] ?? 'array';

            if ((is_int($id) || is_string($id)) && (string) $id !== '' && is_string($type) && $type !== '') {
                return ['type' => $type, 'id' => (string) $id];
            }
        }

        if (is_object($notifiable)) {
            $key = null;
            $callback = [$notifiable, 'getKey'];

            if (is_callable($callback)) {
                /** @var callable(): mixed $callback */
                $key = $callback();
            } else {
                $variables = get_object_vars($notifiable);
                $key = $variables['id'] ?? null;
            }

            if ((is_int($key) || is_string($key)) && (string) $key !== '') {
                return ['type' => $notifiable::class, 'id' => (string) $key];
            }
        }

        throw new ConfigurationException(
            'Notifiable harus berupa objek dengan getKey()/id atau array dengan key "type" dan "id".',
        );
    }

    private static function emailFrom(mixed $notifiable, string $channel): string
    {
        $route = self::route($notifiable, $channel);

        if (is_string($route) && filter_var($route, FILTER_VALIDATE_EMAIL) !== false) {
            return $route;
        }

        if (is_array($route) && isset($route['email']) && is_string($route['email']) && filter_var($route['email'], FILTER_VALIDATE_EMAIL) !== false) {
            return $route['email'];
        }

        if (is_string($notifiable) && filter_var($notifiable, FILTER_VALIDATE_EMAIL) !== false) {
            return $notifiable;
        }

        if (is_array($notifiable) && isset($notifiable['email']) && is_string($notifiable['email']) && filter_var($notifiable['email'], FILTER_VALIDATE_EMAIL) !== false) {
            return $notifiable['email'];
        }

        if (is_object($notifiable)) {
            $data = self::objectArray($notifiable);

            if (isset($data['email']) && is_string($data['email']) && filter_var($data['email'], FILTER_VALIDATE_EMAIL) !== false) {
                return $data['email'];
            }
        }

        throw new ConfigurationException(
            'Penerima notifikasi tidak memiliki alamat email. Tambahkan routeNotificationFor("mail") atau atribut email.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function objectArray(object $value): array
    {
        $callback = [$value, 'toArray'];

        if (is_callable($callback)) {
            /** @var callable(): mixed $callback */
            $data = $callback();

            return is_array($data) ? $data : [];
        }

        return get_object_vars($value);
    }
}
