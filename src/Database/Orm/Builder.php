<?php

declare(strict_types=1);

namespace SmileCore\Database\Orm;

use SmileCore\Database\Pagination\Paginator;
use SmileCore\Database\Query\QueryBuilder;
use SmileCore\Exception\SmileException;

/**
 * Wraps the row-level query builder and hydrates models.
 *
 * `with()` performs one query per relation for the whole result set, so listing 100 rows
 * with one relation costs 2 queries instead of 101.
 */
final class Builder
{
    /**
     * @var list<string>
     */
    private array $eagerLoad = [];

    /**
     * @param class-string<Model> $modelClass
     */
    public function __construct(
        private readonly string $modelClass,
        private readonly QueryBuilder $query,
    ) {
    }

    public function where(string $column, mixed $operatorOrValue, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $this->query->where($column, $operatorOrValue);
        } else {
            $this->query->where($column, $operatorOrValue, $value);
        }

        return $this;
    }

    public function orWhere(string $column, mixed $operatorOrValue, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $this->query->orWhere($column, $operatorOrValue);
        } else {
            $this->query->orWhere($column, $operatorOrValue, $value);
        }

        return $this;
    }

    public function whereNull(string $column): self
    {
        $this->query->whereNull($column);

        return $this;
    }

    public function whereNotNull(string $column): self
    {
        $this->query->whereNotNull($column);

        return $this;
    }

    /**
     * @param list<mixed> $values
     */
    public function whereIn(string $column, array $values): self
    {
        $this->query->whereIn($column, $values);

        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        $this->query->orderBy($column, $direction);

        return $this;
    }

    public function limit(int $limit): self
    {
        $this->query->limit($limit);

        return $this;
    }

    public function offset(int $offset): self
    {
        $this->query->offset($offset);

        return $this;
    }

    /**
     * @param string|list<string> $relations
     */
    public function with(string|array $relations): self
    {
        $relations = is_string($relations) ? [$relations] : $relations;

        foreach ($relations as $relation) {
            $this->eagerLoad[] = $relation;
        }

        return $this;
    }

    public function get(): Collection
    {
        $class = $this->modelClass;
        $models = array_map(
            static fn (array $row): Model => $class::hydrate($row),
            $this->query->get(),
        );

        if ($this->eagerLoad !== []) {
            $this->eagerLoadRelations($models);
        }

        return new Collection($models);
    }

    public function first(): ?Model
    {
        $row = $this->query->first();

        if ($row === null) {
            return null;
        }

        $class = $this->modelClass;
        $models = [$class::hydrate($row)];

        if ($this->eagerLoad !== []) {
            $this->eagerLoadRelations($models);
        }

        return $models[0];
    }

    public function find(mixed $id): ?Model
    {
        $class = $this->modelClass;
        $prototype = new $class();

        return $this->where($prototype->getKeyName(), $id)->first();
    }

    public function count(): int
    {
        return $this->query->count();
    }

    /**
     * @return Paginator<Model>
     */
    public function paginate(int $perPage = 15, int $page = 1): Paginator
    {
        $paginator = $this->query->paginate($perPage, $page);
        $class = $this->modelClass;
        $models = array_map(
            static fn (array $row): Model => $class::hydrate($row),
            $paginator->items(),
        );

        if ($this->eagerLoad !== []) {
            $this->eagerLoadRelations($models);
        }

        return new Paginator(
            $models,
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
        );
    }

    public function exists(): bool
    {
        return $this->query->exists();
    }

    public function value(string $column): mixed
    {
        return $this->query->value($column);
    }

    /**
     * @return list<mixed>
     */
    public function pluck(string $column): array
    {
        return $this->query->pluck($column);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): Model
    {
        $class = $this->modelClass;

        return $class::create($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(array $attributes): int
    {
        return $this->query->update($attributes);
    }

    public function delete(): int
    {
        return $this->query->delete();
    }

    /**
     * @return array{sql: string, bindings: list<mixed>}
     */
    public function toSql(): array
    {
        return $this->query->toSql();
    }

    /**
     * @param list<Model> $models
     */
    private function eagerLoadRelations(array $models): void
    {
        $class = $this->modelClass;
        $prototype = new $class();

        foreach ($this->eagerLoad as $name) {
            if (!method_exists($prototype, $name)) {
                throw new SmileException(sprintf('Relasi "%s" tidak ada pada %s.', $name, $class));
            }

            $relation = $prototype->relationInstance($name);
            $results = $relation->eagerResults($models);

            foreach ($models as $model) {
                $model->setRelation($name, $results[spl_object_id($model)] ?? null);
            }
        }
    }
}
