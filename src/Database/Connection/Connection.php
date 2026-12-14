<?php

declare(strict_types=1);

namespace SmileCore\Database\Connection;

use Closure;
use PDO;
use PDOException;
use SmileCore\Database\Query\QueryBuilder;
use SmileCore\Exception\SmileException;
use Throwable;

/**
 * A single PDO connection (blueprint §2.1: all SQL goes through prepared statements).
 *
 * The PDO handle is created lazily, so CLI commands that never touch the database do not
 * open a connection. Every executed statement increments a counter, which is what the N+1
 * tests assert against.
 */
final class Connection
{
    private ?PDO $pdo = null;

    private int $queryCount = 0;

    private bool $logging = false;

    /**
     * @var list<array{sql: string, bindings: list<mixed>, time: float}>
     */
    private array $log = [];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
        private readonly string $name = 'default',
    ) {
    }

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $driver = $this->driver();

        if ($driver !== 'mysql') {
            throw new SmileException(sprintf(
                'Driver database "%s" tidak didukung di v1. Gunakan MySQL/MariaDB.',
                $driver,
            ));
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $this->stringConfig('host', '127.0.0.1'),
            $this->intConfig('port', 3306),
            $this->stringConfig('database', ''),
            $this->stringConfig('charset', 'utf8mb4'),
        );

        try {
            $this->pdo = new PDO(
                $dsn,
                $this->stringConfig('username', ''),
                $this->stringConfig('password', ''),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_STRINGIFY_FETCHES => false,
                ],
            );
        } catch (PDOException $exception) {
            throw new SmileException(
                sprintf('Koneksi database "%s" gagal: %s', $this->name, $exception->getMessage()),
                0,
                $exception,
            );
        }

        return $this->pdo;
    }

    /**
     * @param list<mixed> $bindings
     *
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $bindings = []): array
    {
        $statement = $this->run($sql, $bindings);

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();

        return $rows;
    }

    /**
     * @param list<mixed> $bindings
     *
     * @return array<string, mixed>|null
     */
    public function selectOne(string $sql, array $bindings = []): ?array
    {
        $statement = $this->run($sql, $bindings);

        /** @var array<string, mixed>|false $row */
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Executes a write statement and returns the affected row count.
     *
     * @param list<mixed> $bindings
     */
    public function statement(string $sql, array $bindings = []): int
    {
        return $this->run($sql, $bindings)->rowCount();
    }

    /**
     * @template T
     *
     * @param Closure(self): T $callback
     *
     * @return T
     */
    public function transaction(Closure $callback): mixed
    {
        $this->beginTransaction();

        try {
            $result = $callback($this);
            $this->pdo()->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo()->inTransaction()) {
                $this->pdo()->rollBack();
            }

            throw $exception;
        }
    }

    public function beginTransaction(): void
    {
        $this->pdo()->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo()->commit();
    }

    public function rollBack(): void
    {
        if ($this->pdo()->inTransaction()) {
            $this->pdo()->rollBack();
        }
    }

    public function lastInsertId(): string
    {
        return (string) $this->pdo()->lastInsertId();
    }

    public function table(string $table): QueryBuilder
    {
        return new QueryBuilder($this, $table);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function driver(): string
    {
        return $this->stringConfig('driver', 'mysql');
    }

    public function database(): string
    {
        return $this->stringConfig('database', '');
    }

    public function enableQueryLog(): void
    {
        $this->logging = true;
        $this->log = [];
    }

    public function disableQueryLog(): void
    {
        $this->logging = false;
    }

    public function queryCount(): int
    {
        return $this->queryCount;
    }

    public function resetQueryCount(): void
    {
        $this->queryCount = 0;
    }

    /**
     * @return list<array{sql: string, bindings: list<mixed>, time: float}>
     */
    public function queryLog(): array
    {
        return $this->log;
    }

    /**
     * @param list<mixed> $bindings
     */
    private function run(string $sql, array $bindings): \PDOStatement
    {
        $startedAt = microtime(true);
        $statement = $this->pdo()->prepare($sql);

        try {
            $statement->execute($bindings);
        } catch (PDOException $exception) {
            throw new SmileException(
                sprintf('Query gagal: %s (%s)', $exception->getMessage(), $sql),
                0,
                $exception,
            );
        }

        $this->queryCount++;

        if ($this->logging) {
            $this->log[] = [
                'sql' => $sql,
                'bindings' => $bindings,
                'time' => microtime(true) - $startedAt,
            ];
        }

        return $statement;
    }

    private function stringConfig(string $key, string $default): string
    {
        $value = $this->config[$key] ?? $default;

        return is_scalar($value) ? (string) $value : $default;
    }

    private function intConfig(string $key, int $default): int
    {
        $value = $this->config[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }
}
