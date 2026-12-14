<?php

declare(strict_types=1);

namespace SmileCore\Database\Factory;

use Closure;
use SmileCore\Database\Connection\Connection;
use SmileCore\Database\Orm\Model;
use SmileCore\Support\Str;

/**
 * Produces rows for tests and seeders.
 *
 * Factories insert through the query builder, so they work for any table without needing a
 * model class. Values are merged left-to-right: definition, then overrides.
 */
abstract class Factory
{
    protected string $table = '';

    /**
     * @var (Closure(string|null): Connection)|null
     */
    private static ?Closure $connectionResolver = null;

    /**
     * @param Closure(string|null): Connection $resolver
     */
    public static function setConnectionResolver(Closure $resolver): void
    {
        self::$connectionResolver = $resolver;
    }

    /**
     * @return array<string, mixed>
     */
    abstract public function definition(): array;

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    public function make(array $attributes = []): array
    {
        return array_replace($this->definition(), $attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed> row including the generated id
     */
    public function create(array $attributes = []): array
    {
        $row = $this->make($attributes);
        $id = $this->connection()->table($this->tableName())->insertGetId($row);

        return ['id' => $id] + $row;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return list<array<string, mixed>>
     */
    public function createMany(int $count, array $attributes = []): array
    {
        $rows = [];

        for ($i = 0; $i < max(0, $count); $i++) {
            $rows[] = $this->create($attributes);
        }

        return $rows;
    }

    public function tableName(): string
    {
        if ($this->table !== '') {
            return $this->table;
        }

        $class = str_replace('Factory', '', Str::classBasename(static::class));

        return Str::tableName($class);
    }

    protected function connection(): Connection
    {
        if (self::$connectionResolver === null) {
            throw new \SmileCore\Exception\SmileException(
                'Connection resolver belum diatur. Daftarkan DatabaseServiceProvider lebih dulu.',
            );
        }

        return (self::$connectionResolver)(null);
    }
}
