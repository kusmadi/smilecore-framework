<?php

declare(strict_types=1);

namespace SmileCore\Database\Schema;

/**
 * One column in a CREATE TABLE statement, configured fluently from a migration.
 */
final class ColumnDefinition
{
    private bool $nullable = false;

    private bool $hasDefault = false;

    private mixed $default = null;

    private bool $unique = false;

    private bool $index = false;

    private bool $primary = false;

    private bool $autoIncrement = false;

    public function __construct(
        public readonly string $name,
        private readonly string $type,
    ) {
    }

    public function nullable(bool $value = true): self
    {
        $this->nullable = $value;

        return $this;
    }

    public function default(mixed $value): self
    {
        $this->hasDefault = true;
        $this->default = $value;

        return $this;
    }

    public function unique(): self
    {
        $this->unique = true;

        return $this;
    }

    public function index(): self
    {
        $this->index = true;

        return $this;
    }

    public function primary(): self
    {
        $this->primary = true;

        return $this;
    }

    public function autoIncrement(): self
    {
        $this->autoIncrement = true;

        return $this;
    }

    public function isUnique(): bool
    {
        return $this->unique;
    }

    public function isIndex(): bool
    {
        return $this->index;
    }

    public function toSql(string $quotedName): string
    {
        $parts = [$quotedName, $this->type];

        if ($this->autoIncrement) {
            $parts[] = 'not null';
            $parts[] = 'auto_increment';
        } elseif ($this->nullable) {
            $parts[] = 'null';
        } else {
            $parts[] = 'not null';
        }

        if ($this->hasDefault) {
            $parts[] = 'default ' . $this->defaultSql();
        }

        if ($this->primary) {
            $parts[] = 'primary key';
        }

        return implode(' ', $parts);
    }

    private function defaultSql(): string
    {
        if ($this->default === null) {
            return 'null';
        }

        if (is_bool($this->default)) {
            return $this->default ? '1' : '0';
        }

        if (is_int($this->default) || is_float($this->default)) {
            return (string) $this->default;
        }

        return "'" . str_replace("'", "''", (string) $this->default) . "'";
    }
}
