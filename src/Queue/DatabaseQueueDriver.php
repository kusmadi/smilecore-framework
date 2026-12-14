<?php

declare(strict_types=1);

namespace SmileCore\Queue;

use DateTimeImmutable;
use DateTimeZone;
use SmileCore\Database\Connection\Connection;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;
use Throwable;

/**
 * Durable queue on top of MySQL (blueprint §34): no daemon, so shared hosting can run
 * `php smile queue:work` from cron.
 *
 * Reservation uses `SELECT ... FOR UPDATE SKIP LOCKED`, so two concurrent workers never take
 * the same row. A reservation older than `staleAfter` seconds is considered abandoned and may
 * be picked up again, which covers a worker killed mid-job.
 *
 * `SKIP LOCKED` baru ada di MariaDB 10.6+ dan MySQL 8.0+. Versi server diperiksa dari
 * `select version()` (di-cache per worker); server yang lebih lama mendapat pesan jelas
 * berisi versi minimum, bukan error SQL `skip locked` dari database.
 */
final class DatabaseQueueDriver implements QueueDriver
{
    private readonly string $table;

    private readonly string $failedTable;

    private ?string $serverVersion = null;

    public function __construct(
        private readonly Connection $connection,
        string $table = 'jobs',
        string $failedTable = 'failed_jobs',
        private readonly int $staleAfter = 300,
    ) {
        $this->table = $this->ident($table, 'queue.table');
        $this->failedTable = $this->ident($failedTable, 'queue.failed_table');
    }

    public function push(Job $job, string $queue, int $delaySeconds, int $maxAttempts, int $retryAfter): string
    {
        $payload = QueuePayload::encode($job);
        $now = $this->now();

        $id = $this->guard(fn (): int => $this->connection->table($this->table)->insertGetId([
            'queue' => $queue,
            'payload' => $payload,
            'attempts' => 0,
            'max_attempts' => max(1, $maxAttempts),
            'retry_after' => max(0, $retryAfter),
            'available_at' => $this->timestamp(max(0, $delaySeconds)),
            'reserved_at' => null,
            'created_at' => $now,
        ]));

        return (string) $id;
    }

    public function reserve(string $queue): ?ReservedJob
    {
        $this->assertSkipLockedSupported();

        $now = $this->now();
        $staleBefore = $this->timestamp(-max(1, $this->staleAfter));

        return $this->guard(fn (): ?ReservedJob => $this->connection->transaction(function (Connection $connection) use ($queue, $now, $staleBefore): ?ReservedJob {
            $row = $connection->selectOne(sprintf(
                'select id, queue, payload, attempts, max_attempts, retry_after from `%s`'
                . ' where queue = ? and available_at <= ? and (reserved_at is null or reserved_at <= ?)'
                . ' order by id asc limit 1 for update skip locked',
                $this->table,
            ), [$queue, $now, $staleBefore]);

            if ($row === null) {
                return null;
            }

            $id = (int) $row['id'];
            $attempts = (int) $row['attempts'] + 1;

            $connection->statement(
                sprintf('update `%s` set reserved_at = ?, attempts = ? where id = ?', $this->table),
                [$now, $attempts, $id],
            );

            return new ReservedJob(
                (string) $id,
                (string) $row['queue'],
                (string) $row['payload'],
                $attempts,
                (int) $row['max_attempts'],
                (int) $row['retry_after'],
            );
        }));
    }

    public function delete(ReservedJob $job): void
    {
        $this->guard(fn (): int => $this->connection->table($this->table)->where('id', (int) $job->id)->delete());
    }

    public function release(ReservedJob $job, int $delaySeconds): void
    {
        $this->guard(fn (): int => $this->connection->table($this->table)
            ->where('id', (int) $job->id)
            ->update([
                'reserved_at' => null,
                'available_at' => $this->timestamp(max(0, $delaySeconds)),
            ]));
    }

    public function fail(ReservedJob $job, Throwable $error): void
    {
        $this->guard(fn (): int => $this->connection->transaction(function (Connection $connection) use ($job, $error): int {
            $connection->table($this->failedTable)->insert([
                'queue' => $job->queue,
                'payload' => $job->payload,
                'attempts' => $job->attempts,
                'exception' => mb_substr($error->getMessage(), 0, 2000),
                'failed_at' => $this->now(),
            ]);

            $connection->table($this->table)->where('id', (int) $job->id)->delete();

            return 1;
        }));
    }

    public function size(string $queue): int
    {
        return $this->guard(fn (): int => $this->connection->table($this->table)->where('queue', $queue)->count());
    }

    public function failed(int $limit = 50): array
    {
        $limit = min(200, max(1, $limit));

        return $this->guard(function () use ($limit): array {
            $rows = $this->connection->table($this->failedTable)
                ->select(['id', 'queue', 'exception', 'failed_at'])
                ->orderBy('id', 'desc')
                ->limit($limit)
                ->get();

            $failed = [];

            foreach ($rows as $row) {
                $failed[] = [
                    'id' => (int) $row['id'],
                    'queue' => (string) $row['queue'],
                    'exception' => (string) $row['exception'],
                    'failed_at' => (string) $row['failed_at'],
                ];
            }

            return $failed;
        });
    }

    public function retryFailed(?int $id = null): int
    {
        return $this->guard(fn (): int => $this->connection->transaction(function (Connection $connection) use ($id): int {
            $query = $connection->table($this->failedTable)
                ->select(['id', 'queue', 'payload', 'attempts', 'failed_at'])
                ->orderBy('id', 'asc')
                ->limit($id === null ? 100 : 1);

            if ($id !== null) {
                $query->where('id', $id);
            }

            $rows = $query->get();
            $retried = 0;

            foreach ($rows as $row) {
                $connection->table($this->table)->insert([
                    'queue' => (string) $row['queue'],
                    'payload' => (string) $row['payload'],
                    'attempts' => 0,
                    'max_attempts' => 3,
                    'retry_after' => 60,
                    'available_at' => $this->now(),
                    'reserved_at' => null,
                    'created_at' => (string) $row['failed_at'],
                ]);

                $connection->table($this->failedTable)->where('id', (int) $row['id'])->delete();
                $retried++;
            }

            return $retried;
        }));
    }

    public function flushFailed(): int
    {
        return $this->guard(fn (): int => $this->connection->statement(sprintf('delete from `%s`', $this->failedTable)));
    }

    private function now(): string
    {
        return $this->timestamp(0);
    }

    private function timestamp(int $offsetSeconds): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify(sprintf('%+d seconds', $offsetSeconds))
            ->format('Y-m-d H:i:s');
    }

    private function ident(string $name, string $key): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            throw new ConfigurationException(sprintf('%s harus nama tabel yang valid, mendapat "%s".', $key, $name));
        }

        return $name;
    }

    /**
     * Turns the MySQL "table missing" error into the exact command that fixes it.
     *
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    /**
     * Server lama menolak `skip locked` dengan error SQL 1064, jadi versinya diperiksa
     * lebih dulu dan worker mendapat pesan yang menyebut versi minimum.
     */
    private function assertSkipLockedSupported(): void
    {
        if ($this->supportsSkipLocked()) {
            return;
        }

        throw new ConfigurationException(sprintf(
            'Queue database membutuhkan MariaDB 10.6+ atau MySQL 8.0+ untuk `SKIP LOCKED`; '
            . 'server ini melaporkan "%s". Upgrade database sebelum menjalankan `php smile queue:work`.',
            $this->serverVersion(),
        ));
    }

    private function supportsSkipLocked(): bool
    {
        $version = $this->serverVersion();
        $mariadb = str_contains(strtolower($version), 'mariadb');
        $pattern = $mariadb ? '/(\d+\.\d+\.\d+)-MariaDB/i' : '/(\d+\.\d+\.\d+)/';

        return preg_match($pattern, $version, $matches) === 1
            && version_compare($matches[1], $mariadb ? '10.6.0' : '8.0.0', '>=');
    }

    private function serverVersion(): string
    {
        if ($this->serverVersion !== null) {
            return $this->serverVersion;
        }

        $row = $this->connection->selectOne('select version() as version');

        return $this->serverVersion = (string) ($row['version'] ?? 'tidak diketahui');
    }

    private function guard(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (SmileException $exception) {
            $message = strtolower($exception->getMessage());

            if (str_contains($message, '1146') || str_contains($message, "doesn't exist") || str_contains($message, 'tabel')) {
                throw new SmileException(sprintf(
                    'Tabel queue `%s`/`%s` belum tersedia. Jalankan: php smile migrate',
                    $this->table,
                    $this->failedTable,
                ), 0, $exception);
            }

            throw $exception;
        }
    }
}
