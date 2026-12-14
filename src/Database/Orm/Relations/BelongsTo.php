<?php

declare(strict_types=1);

namespace SmileCore\Database\Orm\Relations;

use SmileCore\Database\Orm\Model;
use SmileCore\Database\Orm\Relation;

final class BelongsTo extends Relation
{
    public function getResults(): ?Model
    {
        $value = $this->parent->getAttribute($this->foreignKey);

        if ($value === null) {
            return null;
        }

        return $this->query()->where($this->ownerKey, $value)->first();
    }

    public function eagerResults(array $models): array
    {
        $keys = [];

        foreach ($models as $model) {
            $value = $model->getAttribute($this->foreignKey);

            if ($value !== null && is_scalar($value)) {
                $keys[] = $value;
            }
        }

        $byOwnerKey = [];

        if ($keys !== []) {
            foreach ($this->query()->whereIn($this->ownerKey, array_values(array_unique($keys)))->get() as $related) {
                $byOwnerKey[(string) $related->getAttribute($this->ownerKey)] = $related;
            }
        }

        $results = [];

        foreach ($models as $model) {
            $value = $model->getAttribute($this->foreignKey);
            $results[spl_object_id($model)] = $value === null ? null : ($byOwnerKey[(string) $value] ?? null);
        }

        return $results;
    }
}
