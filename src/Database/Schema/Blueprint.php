<?php

declare(strict_types=1);

namespace SmileCore\Database\Schema;

use InvalidArgumentException;
use SmileCore\Database\Query\Grammar;

/**
 * Builds a `create table` statement from a migration definition.
 *
 * Only the column types the framework itself needs are provided; adding a type means adding
 * its SQL here, not inventing a DSL keyword that silently does nothing.
 */
final class Blueprint
{
    /**
     * @var list<ColumnDefinition>
     */
    private array $columns = [];

    /**
     * @var list<ForeignKeyDefinition>
     */
    private array $foreignKeys = [];

    private readonly Grammar $grammar;

    public function __construct(private readonly string $table)
    {
        $this->grammar = new Grammar();
    }

    public function id(string $column = 'id'): self
    {
        $this->columns[] = (new ColumnDefinition($column, 'bigint unsigned'))
            ->autoIncrement()
            ->primary();

        return $this;
    }

    public function string(string $column, int $length = 255): ColumnDefinition
    {
        return $this->add($column, sprintf('varchar(%d)', max(1, $length)));
    }

    public function text(string $column): ColumnDefinition
    {
        return $this->add($column, 'text');
    }

    public function integer(string $column): ColumnDefinition
    {
        return $this->add($column, 'int');
    }

    public function bigInteger(string $column, bool $unsigned = false): ColumnDefinition
    {
        return $this->add($column, $unsigned ? 'bigint unsigned' : 'bigint');
    }

    public function boolean(string $column): ColumnDefinition
    {
        return $this->add($column, 'tinyint(1)');
    }

    public function decimal(string $column, int $precision = 10, int $scale = 2): ColumnDefinition
    {
        return $this->add($column, sprintf('decimal(%d,%d)', $precision, $scale));
    }

    public function date(string $column): ColumnDefinition
    {
        return $this->add($column, 'date');
    }

    public function dateTime(string $column): ColumnDefinition
    {
        return $this->add($column, 'datetime');
    }

    public function timestamp(string $column): ColumnDefinition
    {
        return $this->add($column, 'timestamp');
    }

    public function json(string $column): ColumnDefinition
    {
        return $this->add($column, 'json');
    }

    /**
     * @param list<string> $values
     */
    public function enum(string $column, array $values): ColumnDefinition
    {
        if ($values === []) {
            throw new InvalidArgumentException('Enum membutuhkan minimal satu nilai.');
        }

        $escaped = array_map(
            static fn (string $value): string => "'" . str_replace("'", "''", $value) . "'",
            $values,
        );

        return $this->add($column, 'enum(' . implode(', ', $escaped) . ')');
    }

    public function foreignId(string $column): ColumnDefinition
    {
        return $this->bigInteger($column, true)->index();
    }

    /**
     * Adds a foreign key constraint to the table.
     */
    public function foreign(string $column): ForeignKeyDefinition
    {
        $foreignKey = new ForeignKeyDefinition($column);
        $this->foreignKeys[] = $foreignKey;

        return $foreignKey;
    }

    public function timestamps(): void
    {
        $this->add('created_at', 'datetime')->nullable();
        $this->add('updated_at', 'datetime')->nullable();
    }

    public function toSql(): string
    {
        if ($this->columns === []) {
            throw new InvalidArgumentException(sprintf('Tabel "%s" tidak memiliki kolom.', $this->table));
        }

        $definitions = [];
        $indexes = [];

        foreach ($this->columns as $column) {
            $definitions[] = $column->toSql($this->grammar->wrap($column->name));

            if ($column->isUnique()) {
                $indexes[] = $this->indexSql('unique key', $column->name, [$column->name]);
            }

            if ($column->isIndex()) {
                $indexes[] = $this->indexSql('key', $column->name, [$column->name]);
            }
        }

        foreach ($this->foreignKeys as $foreignKey) {
            $indexes[] = $foreignKey->toSql();
        }

        $lines = implode(",\n  ", array_merge($definitions, $indexes));

        return sprintf(
            "create table %s (\n  %s\n) engine=InnoDB default charset=utf8mb4 collate=utf8mb4_unicode_ci",
            $this->grammar->wrap($this->table),
            $lines,
        );
    }

    private function add(string $column, string $type): ColumnDefinition
    {
        $definition = new ColumnDefinition($column, $type);
        $this->columns[] = $definition;

        return $definition;
    }

    /**
     * @param list<string> $columns
     */
    private function indexSql(string $kind, string $baseName, array $columns): string
    {
        $name = sprintf('%s_%s_%s', $this->table, implode('_', $columns), $kind === 'unique key' ? 'unique' : 'index');

        $wrapped = array_map(fn (string $column): string => $this->grammar->wrap($column), $columns);

        return sprintf('%s %s (%s)', $kind, $this->grammar->wrap($name), implode(', ', $wrapped));
    }
}
