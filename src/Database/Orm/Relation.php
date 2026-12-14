<?php

declare(strict_types=1);

namespace SmileCore\Database\Orm;

/**
 * Base relation.
 *
 * Lazy loading answers one parent at a time; `eagerResults()` answers many parents with one
 * query and returns the results keyed by `spl_object_id($model)`, which is how the builder
 * avoids N+1 queries without the relation needing to know its own name.
 */
abstract class Relation
{
    /**
     * @param class-string<Model> $relatedClass
     */
    public function __construct(
        protected readonly Model $parent,
        protected readonly string $relatedClass,
        protected readonly string $foreignKey,
        protected readonly string $ownerKey,
    ) {
    }

    abstract public function getResults(): Model|Collection|null;

    /**
     * @param list<Model> $models
     *
     * @return array<int, Model|Collection|null>
     */
    abstract public function eagerResults(array $models): array;

    protected function query(): Builder
    {
        $class = $this->relatedClass;

        return $class::query();
    }
}
