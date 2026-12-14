<?php

declare(strict_types=1);

namespace SmileCore\Database\Orm\Relations;

use SmileCore\Database\Orm\Collection;
use SmileCore\Database\Orm\Relation;

final class HasMany extends Relation
{
    public function getResults(): Collection
    {
        $value = $this->parent->getAttribute($this->ownerKey);

        if ($value === null) {
            return new Collection();
        }

        return $this->query()->where($this->foreignKey, $value)->get();
    }

    public function eagerResults(array $models): array
    {
        $keys = [];

        foreach ($models as $model) {
            $value = $model->getAttribute($this->ownerKey);

            if ($value !== null && is_scalar($value)) {
                $keys[] = $value;
            }
        }

        $grouped = [];

        if ($keys !== []) {
            $rows = $this->query()->whereIn($this->foreignKey, array_values(array_unique($keys)))->get();

            foreach ($rows as $related) {
                $foreignValue = $related->getAttribute($this->foreignKey);
                $grouped[(string) $foreignValue][] = $related;
            }
        }

        $results = [];

        foreach ($models as $model) {
            $value = $model->getAttribute($this->ownerKey);
            $items = $value === null ? [] : ($grouped[(string) $value] ?? []);
            $results[spl_object_id($model)] = new Collection($items);
        }

        return $results;
    }
}
