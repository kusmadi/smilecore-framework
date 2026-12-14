<?php

declare(strict_types=1);

namespace SmileCore\Database\Exception;

use SmileCore\Exception\SmileException;

/**
 * Thrown when lazy loading is disabled and code touches an unloaded relation.
 *
 * Enabling `Model::preventLazyLoading()` in tests turns a silent N+1 into a failing test.
 */
final class LazyLoadingViolationException extends SmileException
{
    /**
     * @param class-string $model
     */
    public static function forRelation(string $model, string $relation): self
    {
        return new self(sprintf(
            'Lazy loading relasi "%s" pada %s ditolak. Gunakan with(\'%s\') pada query.',
            $relation,
            $model,
            $relation,
        ));
    }
}
