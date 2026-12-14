<?php

declare(strict_types=1);

namespace SmileCore\Database\Schema;

use InvalidArgumentException;
use SmileCore\Database\Query\Grammar;

/**
 * One foreign key constraint in a CREATE TABLE statement, configured fluently from a
 * migration: `$table->foreign('user_id')->references('id')->on('users')->onDelete('cascade')`.
 */
final class ForeignKeyDefinition
{
    /**
     * Actions MySQL and MariaDB accept after `on delete`.
     *
     * @var list<string>
     */
    public const ACTIONS = ['cascade', 'restrict', 'set null', 'no action', 'set default'];

    private ?string $references = null;

    private ?string $on = null;

    private ?string $onDelete = null;

    public function __construct(public readonly string $column)
    {
        self::assertIdentifier($column, 'Kolom');
    }

    public function references(string $column = 'id'): self
    {
        $this->references = self::assertIdentifier($column, 'Kolom tujuan');

        return $this;
    }

    public function on(string $table): self
    {
        $this->on = self::assertIdentifier($table, 'Tabel tujuan');

        return $this;
    }

    /**
     * `$action` is validated here so a typo becomes an error, never SQL that MySQL rejects
     * at migrate time.
     */
    public function onDelete(string $action): self
    {
        $this->onDelete = self::normalizeAction($action);

        return $this;
    }

    public function toSql(): string
    {
        if ($this->references === null || $this->on === null) {
            throw new InvalidArgumentException(sprintf(
                'Foreign key untuk kolom "%s" membutuhkan references() dan on().',
                $this->column,
            ));
        }

        $grammar = new Grammar();
        $sql = sprintf(
            'foreign key (%s) references %s (%s)',
            $grammar->wrap($this->column),
            $grammar->wrap($this->on),
            $grammar->wrap($this->references),
        );

        if ($this->onDelete !== null) {
            $sql .= ' on delete ' . $this->onDelete;
        }

        return $sql;
    }

    /**
     * @return string lowercase action from {@see self::ACTIONS}
     */
    public static function normalizeAction(string $action): string
    {
        $normalized = (string) preg_replace('/\s+/', ' ', strtolower(trim($action)));

        if (!in_array($normalized, self::ACTIONS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Aksi onDelete tidak dikenal: "%s". Pakai salah satu: %s.',
                $action,
                implode(', ', self::ACTIONS),
            ));
        }

        return $normalized;
    }

    private static function assertIdentifier(string $identifier, string $label): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier) !== 1) {
            throw new InvalidArgumentException(sprintf('%s tidak valid: "%s".', $label, $identifier));
        }

        return $identifier;
    }
}
