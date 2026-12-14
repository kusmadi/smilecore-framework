<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use DateTimeImmutable;
use DateTimeZone;
use SmileCore\Database\Connection\Connection;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;

/**
 * In-app notifications in a `notifications` table (blueprint §36).
 *
 * Rows are scoped by notifiable type and id, so one user never sees another user's inbox.
 */
final class DatabaseNotificationStore implements NotificationStore
{
    private readonly string $table;

    public function __construct(
        private readonly Connection $connection,
        string $table = 'notifications',
    ) {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) !== 1) {
            throw new ConfigurationException(sprintf('notification.channels.database.table tidak valid: "%s".', $table));
        }

        $this->table = $table;
    }

    public function create(mixed $notifiable, Notification $notification, array $data): string
    {
        $target = NotificationTarget::identifier($notifiable);
        $id = self::uuid();
        $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $this->guard(fn (): int => $this->connection->table($this->table)->insert([
            'id' => $id,
            'type' => mb_substr($notification->type(), 0, 191),
            'notifiable_type' => mb_substr($target['type'], 0, 191),
            'notifiable_id' => mb_substr($target['id'], 0, 191),
            'data' => $encoded,
            'read_at' => null,
            'created_at' => $this->now(),
        ]));

        return $id;
    }

    /**
     * @return list<array{id: string, type: string, data: array<string, mixed>, read_at: string|null, created_at: string}>
     */
    public function forNotifiable(mixed $notifiable, bool $unreadOnly = false, int $limit = 25): array
    {
        $target = NotificationTarget::identifier($notifiable);
        $limit = min(100, max(1, $limit));

        return $this->guard(function () use ($target, $unreadOnly, $limit): array {
            $query = $this->connection->table($this->table)
                ->select(['id', 'type', 'data', 'read_at', 'created_at'])
                ->where('notifiable_type', $target['type'])
                ->where('notifiable_id', $target['id']);

            if ($unreadOnly) {
                $query->whereNull('read_at');
            }

            $items = [];

            foreach ($query->orderBy('created_at', 'desc')->limit($limit)->get() as $row) {
                $decoded = json_decode((string) $row['data'], true);
                $items[] = [
                    'id' => (string) $row['id'],
                    'type' => (string) $row['type'],
                    'data' => is_array($decoded) ? $decoded : [],
                    'read_at' => $row['read_at'] === null ? null : (string) $row['read_at'],
                    'created_at' => (string) $row['created_at'],
                ];
            }

            return $items;
        });
    }

    public function unreadCount(mixed $notifiable): int
    {
        $target = NotificationTarget::identifier($notifiable);

        return $this->guard(fn (): int => $this->connection->table($this->table)
            ->where('notifiable_type', $target['type'])
            ->where('notifiable_id', $target['id'])
            ->whereNull('read_at')
            ->count());
    }

    public function markAsRead(string $id, mixed $notifiable): bool
    {
        $target = NotificationTarget::identifier($notifiable);

        $affected = $this->guard(fn (): int => $this->connection->table($this->table)
            ->where('id', $id)
            ->where('notifiable_type', $target['type'])
            ->where('notifiable_id', $target['id'])
            ->whereNull('read_at')
            ->update(['read_at' => $this->now()]));

        return $affected > 0;
    }

    public function markAllAsRead(mixed $notifiable): int
    {
        $target = NotificationTarget::identifier($notifiable);

        return $this->guard(fn (): int => $this->connection->table($this->table)
            ->where('notifiable_type', $target['type'])
            ->where('notifiable_id', $target['id'])
            ->whereNull('read_at')
            ->update(['read_at' => $this->now()]));
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private function guard(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (SmileException $exception) {
            $message = strtolower($exception->getMessage());

            if (str_contains($message, '1146') || str_contains($message, "doesn't exist")) {
                throw new SmileException(sprintf(
                    'Tabel `%s` belum tersedia. Jalankan: php smile migrate',
                    $this->table,
                ), 0, $exception);
            }

            throw $exception;
        }
    }

    private function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
