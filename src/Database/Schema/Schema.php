<?php

declare(strict_types=1);

namespace SmileCore\Database\Schema;

use Closure;
use InvalidArgumentException;
use SmileCore\Database\Connection\Connection;
use SmileCore\Database\Query\Grammar;

/**
 * DDL operations used by migrations and `smile db:show`.
 */
final class Schema
{
    private readonly Grammar $grammar;

    public function __construct(private readonly Connection $connection)
    {
        $this->grammar = new Grammar();
    }

    public function hasTable(string $table): bool
    {
        $row = $this->connection->selectOne(
            'select count(*) as aggregate from information_schema.tables where table_schema = ? and table_name = ?',
            [$this->connection->database(), $table],
        );

        return (int) ($row['aggregate'] ?? 0) > 0;
    }

    /**
     * @param Closure(Blueprint): void $callback
     */
    public function create(string $table, Closure $callback): void
    {
        $blueprint = new Blueprint($table);
        $callback($blueprint);

        $this->connection->statement($blueprint->toSql());
    }

    public function drop(string $table): void
    {
        $this->connection->statement('drop table ' . $this->grammar->wrap($table));
    }

    public function dropIfExists(string $table): void
    {
        $this->connection->statement('drop table if exists ' . $this->grammar->wrap($table));
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        $rows = $this->connection->select(
            'select table_name as name from information_schema.tables where table_schema = ? and table_type = ? order by table_name',
            [$this->connection->database(), 'BASE TABLE'],
        );

        return array_values(array_map(
            static fn (array $row): string => (string) $row['name'],
            $rows,
        ));
    }

    public function rowCount(string $table): int
    {
        $row = $this->connection->selectOne(
            'select count(*) as aggregate from ' . $this->grammar->wrap($table),
        );

        return (int) ($row['aggregate'] ?? 0);
    }

    /**
     * Adds an index to an existing table.
     *
     * The call is idempotent: it returns false when the table does not exist or when an
     * index with that name is already there. That makes it safe for a migration that must
     * also run on installations created before the index existed.
     *
     * @param string|list<string> $columns
     */
    public function createIndex(string $table, string|array $columns, ?string $name = null): bool
    {
        $columns = is_string($columns) ? [$columns] : $columns;

        if ($columns === []) {
            throw new InvalidArgumentException('createIndex membutuhkan minimal satu kolom.');
        }

        $this->assertIdentifier($table);

        foreach ($columns as $column) {
            $this->assertIdentifier($column);
        }

        $name ??= $table . '_' . implode('_', $columns) . '_index';
        $this->assertIdentifier($name);

        if (!$this->hasTable($table) || $this->hasIndex($table, $name)) {
            return false;
        }

        $this->connection->statement(sprintf(
            'alter table %s add index %s (%s)',
            $this->grammar->wrap($table),
            $this->grammar->wrap($name),
            implode(', ', array_map(fn (string $column): string => $this->grammar->wrap($column), $columns)),
        ));

        return true;
    }

    private function hasIndex(string $table, string $name): bool
    {
        $row = $this->connection->selectOne(
            'select count(*) as aggregate from information_schema.statistics where table_schema = ? and table_name = ? and index_name = ?',
            [$this->connection->database(), $table, $name],
        );

        return (int) ($row['aggregate'] ?? 0) > 0;
    }

    private function assertIdentifier(string $identifier): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier) !== 1) {
            throw new InvalidArgumentException(sprintf('Nama identifier tidak valid: "%s".', $identifier));
        }
    }
}
