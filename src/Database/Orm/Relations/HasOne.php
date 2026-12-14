<?php

declare(strict_types=1);

namespace SmileCore\Database\Orm\Relations;

use SmileCore\Database\Orm\Model;
use SmileCore\Database\Orm\Relation;

final class HasOne extends Relation
{
    public function getResults(): ?Model
    {
        $value = $this->parent->getAttribute($this->ownerKey);

        if ($value === null) {
            return null;
        }

        return $this->query()->where($this->foreignKey, $value)->first();
    }

    public function eagerResults(array $models): array
    {
        $hasMany = new HasMany($this->parent, $this->relatedClass, $this->foreignKey, $this->ownerKey);
        $results = [];

        foreach ($hasMany->eagerResults($models) as $id => $collection) {
            $results[$id] = $collection instanceof \SmileCore\Database\Orm\Collection ? $collection->first() : null;
        }

        return $results;
    }
}
