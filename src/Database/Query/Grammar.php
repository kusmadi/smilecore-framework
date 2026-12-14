<?php

declare(strict_types=1);

namespace SmileCore\Database\Query;

use InvalidArgumentException;

/**
 * MySQL grammar.
 *
 * Identifiers are validated against a strict pattern before being wrapped in backticks, so a
 * column name arriving from user input fails loudly instead of becoming SQL (blueprint §13.1
 * no. 1). Values are always bound.
 */
final class Grammar
{
    /**
     * @param list<string> $columns
     * @param list<array<string, mixed>> $wheres
     * @param list<array{column: string, direction: string}> $orders
     *
     * @return array{sql: string, bindings: list<mixed>}
     */
    public function select(
        string $table,
        array $columns,
        array $wheres,
        array $orders,
        ?int $limit,
        ?int $offset,
    ): array {
        $bindings = [];
        $sql = 'select ' . $this->columnList($columns) . ' from ' . $this->wrap($table);
        $sql .= $this->compileWheres($wheres, $bindings);

        if ($orders !== []) {
            $compiled = [];

            foreach ($orders as $order) {
                $compiled[] = $this->wrap($order['column']) . ' ' . $order['direction'];
            }

            $sql .= ' order by ' . implode(', ', $compiled);
        }

        if ($limit !== null) {
            $sql .= ' limit ' . $limit;
        }

        if ($offset !== null) {
            $sql .= ' offset ' . $offset;
        }

        return ['sql' => $sql, 'bindings' => $bindings];
    }

    /**
     * @param list<array<string, mixed>> $wheres
     *
     * @return array{sql: string, bindings: list<mixed>}
     */
    public function count(string $table, array $wheres): array
    {
        $bindings = [];
        $sql = 'select count(*) as aggregate from ' . $this->wrap($table);
        $sql .= $this->compileWheres($wheres, $bindings);

        return ['sql' => $sql, 'bindings' => $bindings];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{sql: string, bindings: list<mixed>}
     */
    public function insert(string $table, array $data): array
    {
        if ($data === []) {
            throw new InvalidArgumentException('Insert membutuhkan minimal satu kolom.');
        }

        $columns = array_keys($data);
        $placeholders = array_fill(0, count($columns), '?');

        return [
            'sql' => sprintf(
                'insert into %s (%s) values (%s)',
                $this->wrap($table),
                implode(', ', array_map(fn (string $column): string => $this->wrap($column), $columns)),
                implode(', ', $placeholders),
            ),
            'bindings' => array_values($data),
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @param list<array<string, mixed>> $wheres
     *
     * @return array{sql: string, bindings: list<mixed>}
     */
    public function update(string $table, array $data, array $wheres): array
    {
        if ($data === []) {
            throw new InvalidArgumentException('Update membutuhkan minimal satu kolom.');
        }

        $bindings = [];
        $assignments = [];

        foreach ($data as $column => $value) {
            $assignments[] = $this->wrap($column) . ' = ?';
            $bindings[] = $value;
        }

        $sql = 'update ' . $this->wrap($table) . ' set ' . implode(', ', $assignments);
        $sql .= $this->compileWheres($wheres, $bindings);

        return ['sql' => $sql, 'bindings' => $bindings];
    }

    /**
     * @param list<array<string, mixed>> $wheres
     *
     * @return array{sql: string, bindings: list<mixed>}
     */
    public function delete(string $table, array $wheres): array
    {
        $bindings = [];
        $sql = 'delete from ' . $this->wrap($table);
        $sql .= $this->compileWheres($wheres, $bindings);

        return ['sql' => $sql, 'bindings' => $bindings];
    }

    public function wrap(string $identifier): string
    {
        $identifier = trim($identifier);

        if ($identifier === '*') {
            return '*';
        }

        if ($identifier === '') {
            throw new InvalidArgumentException('Identifier SQL tidak boleh kosong.');
        }

        $parts = explode('.', $identifier);
        $wrapped = [];

        foreach ($parts as $part) {
            if ($part === '*') {
                $wrapped[] = '*';

                continue;
            }

            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $part) !== 1) {
                throw new InvalidArgumentException(sprintf('Identifier SQL tidak valid: "%s".', $identifier));
            }

            $wrapped[] = '`' . $part . '`';
        }

        return implode('.', $wrapped);
    }

    /**
     * @param list<array<string, mixed>> $wheres
     * @param list<mixed> $bindings
     */
    public function compileWheres(array $wheres, array &$bindings): string
    {
        if ($wheres === []) {
            return '';
        }

        $clauses = [];

        foreach ($wheres as $index => $where) {
            $boolean = $index === 0 ? '' : ($where['boolean'] === 'or' ? ' or ' : ' and ');
            $clauses[] = $boolean . $this->compileWhere($where, $bindings);
        }

        return ' where ' . implode('', $clauses);
    }

    /**
     * @param array<string, mixed> $where
     * @param list<mixed> $bindings
     */
    private function compileWhere(array $where, array &$bindings): string
    {
        $type = $where['type'];

        if ($type === 'basic') {
            $bindings[] = $where['value'];

            return $this->wrap((string) $where['column']) . ' ' . $this->operator((string) $where['operator']) . ' ?';
        }

        if ($type === 'null') {
            return $this->wrap((string) $where['column']) . ($where['not'] === true ? ' is not null' : ' is null');
        }

        if ($type === 'in') {
            /** @var list<mixed> $values */
            $values = $where['values'];
            $placeholders = [];

            foreach ($values as $value) {
                $bindings[] = $value;
                $placeholders[] = '?';
            }

            return $this->wrap((string) $where['column'])
                . ($where['not'] === true ? ' not in (' : ' in (')
                . implode(', ', $placeholders) . ')';
        }

        if ($type === 'nested') {
            /** @var list<array<string, mixed>> $inner */
            $inner = $where['wheres'];
            $compiled = $this->compileWheres($inner, $bindings);

            // compileWheres() prefixes " where "; inside parentheses only the conditions remain.
            return '(' . substr($compiled, 7) . ')';
        }

        if ($type === 'between') {
            /** @var array{0: mixed, 1: mixed} $values */
            $values = $where['values'];
            $bindings[] = $values[0];
            $bindings[] = $values[1];

            return $this->wrap((string) $where['column'])
                . ($where['not'] === true ? ' not between ? and ?' : ' between ? and ?');
        }

        throw new InvalidArgumentException(sprintf('Tipe where "%s" tidak dikenal.', (string) $type));
    }

    private function operator(string $operator): string
    {
        $normalized = strtolower(trim($operator));
        $allowed = ['=', '!=', '<>', '<', '<=', '>', '>=', 'like', 'not like'];

        if (!in_array($normalized, $allowed, true)) {
            throw new InvalidArgumentException(sprintf('Operator SQL tidak didukung: "%s".', $operator));
        }

        return $normalized;
    }

    /**
     * @param list<string> $columns
     */
    private function columnList(array $columns): string
    {
        if ($columns === []) {
            return '*';
        }

        return implode(', ', array_map(fn (string $column): string => $this->wrap($column), $columns));
    }
}
