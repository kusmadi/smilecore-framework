<?php

declare(strict_types=1);

namespace SmileCore\Database\Query;

use SmileCore\Database\Connection\Connection;
use SmileCore\Database\Pagination\Paginator;
use SmileCore\Exception\SmileException;

/**
 * Fluent SQL builder over one table.
 *
 * Updates and deletes require a where clause; `truncate()` is the explicit escape hatch for
 * "clear everything". This is a deliberate guard against a forgotten where wiping a table.
 */
final class QueryBuilder
{
    /**
     * @var list<string>
     */
    private array $columns = ['*'];

    /**
     * @var list<array<string, mixed>>
     */
    private array $wheres = [];

    /**
     * @var list<array{column: string, direction: string}>
     */
    private array $orders = [];

    private ?int $limit = null;

    private ?int $offset = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly string $table,
        private readonly Grammar $grammar = new Grammar(),
    ) {
    }

    /**
     * @param string|list<string> $columns
     */
    public function select(string|array $columns = ['*']): self
    {
        $this->columns = is_string($columns) ? [$columns] : array_values($columns);

        return $this;
    }

    public function where(string $column, mixed $operatorOrValue, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            return $this->addBasic($column, '=', $operatorOrValue, 'and');
        }

        if ($value === null) {
            return $this->addNull($column, false, 'and');
        }

        return $this->addBasic($column, (string) $operatorOrValue, $value, 'and');
    }

    public function orWhere(string $column, mixed $operatorOrValue, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            return $this->addBasic($column, '=', $operatorOrValue, 'or');
        }

        if ($value === null) {
            return $this->addNull($column, false, 'or');
        }

        return $this->addBasic($column, (string) $operatorOrValue, $value, 'or');
    }

    /**
     * Groups conditions in parentheses, joined with OR, so a search never leaks past an
     * AND filter. Each condition is `[column, operator, value]`.
     *
     * @param list<array{0: string, 1: string, 2: mixed}> $conditions
     */
    public function whereAny(array $conditions): self
    {
        return $this->addNested($conditions, 'and');
    }

    /**
     * @param list<array{0: string, 1: string, 2: mixed}> $conditions
     */
    public function orWhereAny(array $conditions): self
    {
        return $this->addNested($conditions, 'or');
    }

    public function whereNull(string $column): self
    {
        return $this->addNull($column, false, 'and');
    }

    public function whereNotNull(string $column): self
    {
        return $this->addNull($column, true, 'and');
    }

    /**
     * @param list<mixed> $values
     */
    public function whereIn(string $column, array $values): self
    {
        return $this->addIn($column, $values, false, 'and');
    }

    /**
     * @param list<mixed> $values
     */
    public function whereNotIn(string $column, array $values): self
    {
        return $this->addIn($column, $values, true, 'and');
    }

    /**
     * @param array{0: mixed, 1: mixed} $range
     */
    public function whereBetween(string $column, array $range): self
    {
        $this->wheres[] = [
            'type' => 'between',
            'column' => $column,
            'values' => [$range[0], $range[1]],
            'not' => false,
            'boolean' => 'and',
        ];

        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        $direction = strtolower($direction);

        if (!in_array($direction, ['asc', 'desc'], true)) {
            throw new SmileException(sprintf('Arah orderBy harus asc atau desc, mendapat "%s".', $direction));
        }

        $this->orders[] = ['column' => $column, 'direction' => $direction];

        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limit = max(0, $limit);

        return $this;
    }

    public function offset(int $offset): self
    {
        $this->offset = max(0, $offset);

        return $this;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function get(): array
    {
        $compiled = $this->grammar->select(
            $this->table,
            $this->columns,
            $this->wheres,
            $this->orders,
            $this->limit,
            $this->offset,
        );

        return $this->connection->select($compiled['sql'], $compiled['bindings']);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function first(): ?array
    {
        $compiled = $this->grammar->select($this->table, $this->columns, $this->wheres, $this->orders, 1, null);

        return $this->connection->selectOne($compiled['sql'], $compiled['bindings']);
    }

    public function value(string $column): mixed
    {
        $row = (clone $this)->select([$column])->first();

        return $row[$column] ?? null;
    }

    /**
     * @return list<mixed>
     */
    public function pluck(string $column): array
    {
        $rows = (clone $this)->select([$column])->get();

        return array_map(static fn (array $row): mixed => $row[$column] ?? null, $rows);
    }

    public function count(): int
    {
        $compiled = $this->grammar->count($this->table, $this->wheres);
        $row = $this->connection->selectOne($compiled['sql'], $compiled['bindings']);

        return (int) ($row['aggregate'] ?? 0);
    }

    public function exists(): bool
    {
        return $this->count() > 0;
    }

    /**
     * One page of rows plus total count (blueprint §8.4: list output includes pagination).
     *
     * @return Paginator<array<string, mixed>>
     */
    public function paginate(int $perPage = 15, int $page = 1): Paginator
    {
        $perPage = max(1, $perPage);
        $page = max(1, $page);
        $total = $this->count();
        $items = $this->limit($perPage)->offset(($page - 1) * $perPage)->get();

        return new Paginator($items, $total, $perPage, $page);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int
    {
        $compiled = $this->grammar->insert($this->table, $data);

        return $this->connection->statement($compiled['sql'], $compiled['bindings']);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insertGetId(array $data): int
    {
        $this->insert($data);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(array $data): int
    {
        $this->guardWhere('update');

        $compiled = $this->grammar->update($this->table, $data, $this->wheres);

        return $this->connection->statement($compiled['sql'], $compiled['bindings']);
    }

    public function delete(): int
    {
        $this->guardWhere('delete');

        $compiled = $this->grammar->delete($this->table, $this->wheres);

        return $this->connection->statement($compiled['sql'], $compiled['bindings']);
    }

    public function truncate(): void
    {
        $this->connection->statement('truncate table ' . $this->grammar->wrap($this->table));
    }

    /**
     * @return array{sql: string, bindings: list<mixed>}
     */
    public function toSql(): array
    {
        return $this->grammar->select(
            $this->table,
            $this->columns,
            $this->wheres,
            $this->orders,
            $this->limit,
            $this->offset,
        );
    }

    public function table(): string
    {
        return $this->table;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function wheres(): array
    {
        return $this->wheres;
    }

    /**
     * @param list<array{0: string, 1: string, 2: mixed}> $conditions
     */
    private function addNested(array $conditions, string $boolean): self
    {
        if ($conditions === []) {
            throw new SmileException('whereAny membutuhkan minimal satu kondisi.');
        }

        $wheres = [];

        foreach (array_values($conditions) as $index => $condition) {
            if (count($condition) !== 3) {
                throw new SmileException('Setiap kondisi whereAny harus berisi [kolom, operator, nilai].');
            }

            $wheres[] = [
                'type' => 'basic',
                'column' => $condition[0],
                'operator' => $condition[1],
                'value' => $condition[2],
                'boolean' => $index === 0 ? 'and' : 'or',
            ];
        }

        $this->wheres[] = [
            'type' => 'nested',
            'wheres' => $wheres,
            'boolean' => $boolean,
        ];

        return $this;
    }

    private function addBasic(string $column, string $operator, mixed $value, string $boolean): self
    {
        $this->wheres[] = [
            'type' => 'basic',
            'column' => $column,
            'operator' => $operator,
            'value' => $value,
            'boolean' => $boolean,
        ];

        return $this;
    }

    private function addNull(string $column, bool $not, string $boolean): self
    {
        $this->wheres[] = [
            'type' => 'null',
            'column' => $column,
            'not' => $not,
            'boolean' => $boolean,
        ];

        return $this;
    }

    /**
     * @param list<mixed> $values
     */
    private function addIn(string $column, array $values, bool $not, string $boolean): self
    {
        if ($values === []) {
            // An empty IN list is a contradiction; represent it as such instead of emitting `in ()`.
            $values = [null];
        }

        $this->wheres[] = [
            'type' => 'in',
            'column' => $column,
            'values' => array_values($values),
            'not' => $not,
            'boolean' => $boolean,
        ];

        return $this;
    }

    private function guardWhere(string $operation): void
    {
        if ($this->wheres !== []) {
            return;
        }

        throw new SmileException(sprintf(
            '%s tanpa where ditolak pada tabel "%s". Tambahkan kondisi atau gunakan truncate().',
            ucfirst($operation),
            $this->table,
        ));
    }
}
