<?php

declare(strict_types=1);

namespace SmileCore\Database\Orm;

use ArrayAccess;
use ArrayIterator;
use Closure;
use Countable;
use IteratorAggregate;
use SmileCore\Exception\SmileException;
use Traversable;

/**
 * An ordered set of models with the handful of operations the framework needs.
 *
 * @implements IteratorAggregate<int, Model>
 * @implements ArrayAccess<int, Model>
 */
final class Collection implements Countable, IteratorAggregate, ArrayAccess
{
    /**
     * @param list<Model> $items
     */
    public function __construct(private array $items = [])
    {
    }

    /**
     * @return list<Model>
     */
    public function all(): array
    {
        return $this->items;
    }

    public function first(): ?Model
    {
        return $this->items[0] ?? null;
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_map(static fn (Model $model): array => $model->toArray(), $this->items);
    }

    /**
     * @param Closure(Model): mixed $callback
     *
     * @return list<mixed>
     */
    public function map(Closure $callback): array
    {
        return array_map($callback, $this->items);
    }

    /**
     * @param Closure(Model): void $callback
     */
    public function each(Closure $callback): void
    {
        foreach ($this->items as $model) {
            $callback($model);
        }
    }

    /**
     * @return list<mixed>
     */
    public function pluck(string $attribute): array
    {
        return array_map(
            static fn (Model $model): mixed => $model->getAttribute($attribute),
            $this->items,
        );
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    public function offsetExists(mixed $offset): bool
    {
        return is_int($offset) && isset($this->items[$offset]);
    }

    public function offsetGet(mixed $offset): ?Model
    {
        return is_int($offset) ? ($this->items[$offset] ?? null) : null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new SmileException('Collection bersifat read-only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new SmileException('Collection bersifat read-only.');
    }
}
