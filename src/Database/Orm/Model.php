<?php

declare(strict_types=1);

namespace SmileCore\Database\Orm;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use SmileCore\Database\Connection\Connection;
use SmileCore\Database\Exception\LazyLoadingViolationException;
use SmileCore\Database\Exception\ModelNotFoundException;
use SmileCore\Database\Orm\Relations\BelongsTo;
use SmileCore\Database\Orm\Relations\HasMany;
use SmileCore\Database\Orm\Relations\HasOne;
use SmileCore\Exception\SmileException;
use SmileCore\Support\Str;

/**
 * Active-record style model (blueprint §2.1, §8.3).
 *
 * Mass assignment is whitelist-only: `$fillable` empty means `fill()` assigns nothing. Values
 * read through `getAttribute()`/`__get()` are cast; dates become DateTimeImmutable.
 *
 * @phpstan-consistent-constructor
 */
class Model
{
    protected string $table = '';

    protected string $primaryKey = 'id';

    protected bool $incrementing = true;

    protected bool $timestamps = true;

    protected string $connectionName = '';

    /**
     * @var list<string>
     */
    protected array $fillable = [];

    /**
     * @var array<string, string>
     */
    protected array $casts = [];

    /**
     * @var array<string, mixed>
     */
    protected array $attributes = [];

    /**
     * @var array<string, mixed>
     */
    protected array $relations = [];

    protected bool $exists = false;

    /**
     * @var (Closure(string|null): Connection)|null
     */
    private static ?Closure $connectionResolver = null;

    private static bool $preventLazyLoading = false;

    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->fill($attributes);
    }

    /**
     * @param Closure(string|null): Connection $resolver
     */
    public static function setConnectionResolver(Closure $resolver): void
    {
        self::$connectionResolver = $resolver;
    }

    public static function preventLazyLoading(bool $value = true): void
    {
        self::$preventLazyLoading = $value;
    }

    public static function preventsLazyLoading(): bool
    {
        return self::$preventLazyLoading;
    }

    /**
     * Builds a model from a database row without applying the fillable whitelist.
     *
     * @param array<string, mixed> $row
     */
    public static function hydrate(array $row): static
    {
        $model = new static();
        $model->attributes = $row;
        $model->exists = true;

        return $model;
    }

    /**
     * @return Builder
     */
    public static function query(): Builder
    {
        $class = static::class;
        $prototype = new static();

        return new Builder($class, static::resolveConnection($prototype->connectionName)->table($prototype->getTable()));
    }

    public static function find(mixed $id): ?static
    {
        $prototype = new static();
        $model = static::query()->where($prototype->getKeyName(), $id)->first();

        return $model instanceof static ? $model : null;
    }

    public static function findOrFail(mixed $id): static
    {
        $model = static::find($id);

        if ($model === null) {
            throw ModelNotFoundException::forId(static::class, $id);
        }

        return $model;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function create(array $attributes): static
    {
        $model = new static($attributes);
        $model->save();

        return $model;
    }

    public static function all(): Collection
    {
        return static::query()->get();
    }

    public static function resolveConnection(?string $name = null): Connection
    {
        if (self::$connectionResolver === null) {
            throw new SmileException('Connection resolver belum diatur. Daftarkan DatabaseServiceProvider lebih dulu.');
        }

        return (self::$connectionResolver)($name === '' ? null : $name);
    }

    public function getTable(): string
    {
        return $this->table !== '' ? $this->table : Str::tableName(static::class);
    }

    public function getKeyName(): string
    {
        return $this->primaryKey;
    }

    public function getKey(): mixed
    {
        return $this->attributes[$this->primaryKey] ?? null;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function fill(array $attributes): void
    {
        foreach ($attributes as $key => $value) {
            if (!is_string($key) || !$this->isFillable($key)) {
                continue;
            }

            $this->setAttribute($key, $value);
        }
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $type = $this->casts[$key] ?? null;

        if (($type === 'array' || $type === 'json') && is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $this->attributes[$key] = $value;
    }

    public function getAttribute(string $key): mixed
    {
        if (!array_key_exists($key, $this->attributes)) {
            return null;
        }

        return $this->castAttribute($key, $this->attributes[$key]);
    }

    public function __get(string $key): mixed
    {
        if (array_key_exists($key, $this->relations)) {
            return $this->relations[$key];
        }

        if (array_key_exists($key, $this->attributes)) {
            return $this->getAttribute($key);
        }

        if (method_exists($this, $key)) {
            $relation = $this->relationInstance($key);

            if (self::$preventLazyLoading && $this->exists) {
                throw LazyLoadingViolationException::forRelation(static::class, $key);
            }

            return $this->relations[$key] = $relation->getResults();
        }

        return null;
    }

    public function __set(string $key, mixed $value): void
    {
        $this->setAttribute($key, $value);
    }

    public function __isset(string $key): bool
    {
        return array_key_exists($key, $this->attributes) || array_key_exists($key, $this->relations);
    }

    public function setRelation(string $name, mixed $value): void
    {
        $this->relations[$name] = $value;
    }

    public function relationLoaded(string $name): bool
    {
        return array_key_exists($name, $this->relations);
    }

    public function relationInstance(string $name): Relation
    {
        if (!method_exists($this, $name)) {
            throw new SmileException(sprintf('Relasi "%s" tidak ada pada %s.', $name, static::class));
        }

        $relation = $this->{$name}();

        if (!$relation instanceof Relation) {
            throw new SmileException(sprintf('Method "%s::%s" bukan relasi.', static::class, $name));
        }

        return $relation;
    }

    public function save(): bool
    {
        $connection = $this->connection();
        $table = $connection->table($this->getTable());

        if ($this->timestamps) {
            $now = gmdate('Y-m-d H:i:s');

            if (!$this->exists && !array_key_exists('created_at', $this->attributes)) {
                $this->attributes['created_at'] = $now;
            }

            $this->attributes['updated_at'] = $now;
        }

        if (!$this->exists) {
            $id = $table->insertGetId($this->attributes);

            if ($this->incrementing) {
                $this->attributes[$this->primaryKey] = $id;
            }

            $this->exists = true;

            return true;
        }

        $key = $this->getKey();
        $dirty = $this->attributes;
        unset($dirty[$this->primaryKey]);

        if ($key === null || $dirty === []) {
            return true;
        }

        $table->where($this->primaryKey, $key)->update($dirty);

        return true;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(array $attributes): bool
    {
        $this->fill($attributes);

        return $this->save();
    }

    public function delete(): bool
    {
        if (!$this->exists) {
            return false;
        }

        $key = $this->getKey();

        if ($key === null) {
            return false;
        }

        $deleted = $this->connection()->table($this->getTable())->where($this->primaryKey, $key)->delete() > 0;
        $this->exists = false;

        return $deleted;
    }

    public function refresh(): static
    {
        $fresh = static::find($this->getKey());

        if ($fresh === null) {
            throw ModelNotFoundException::forId(static::class, $this->getKey());
        }

        $this->attributes = $fresh->attributes;
        $this->relations = [];
        $this->exists = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [];

        foreach ($this->attributes as $key => $value) {
            $cast = $this->castAttribute($key, $value);

            if ($cast instanceof DateTimeInterface) {
                $cast = $cast->format('Y-m-d H:i:s');
            }

            $result[$key] = $cast;
        }

        foreach ($this->relations as $key => $value) {
            if ($value instanceof Model) {
                $result[$key] = $value->toArray();
            } elseif ($value instanceof Collection) {
                $result[$key] = $value->toArray();
            } else {
                $result[$key] = null;
            }
        }

        return $result;
    }

    public function hasMany(string $relatedClass, ?string $foreignKey = null, ?string $localKey = null): HasMany
    {
        /** @var class-string<Model> $relatedClass */
        $foreignKey = $foreignKey ?? Str::snake(Str::classBasename(static::class)) . '_id';
        $localKey = $localKey ?? $this->primaryKey;

        return new HasMany($this, $relatedClass, $foreignKey, $localKey);
    }

    public function hasOne(string $relatedClass, ?string $foreignKey = null, ?string $localKey = null): HasOne
    {
        /** @var class-string<Model> $relatedClass */
        $foreignKey = $foreignKey ?? Str::snake(Str::classBasename(static::class)) . '_id';
        $localKey = $localKey ?? $this->primaryKey;

        return new HasOne($this, $relatedClass, $foreignKey, $localKey);
    }

    public function belongsTo(string $relatedClass, ?string $foreignKey = null, ?string $ownerKey = null): BelongsTo
    {
        /** @var class-string<Model> $relatedClass */
        $foreignKey = $foreignKey ?? Str::snake(Str::classBasename($relatedClass)) . '_id';
        $ownerKey = $ownerKey ?? 'id';

        return new BelongsTo($this, $relatedClass, $foreignKey, $ownerKey);
    }

    public function isFillable(string $key): bool
    {
        return in_array($key, $this->fillable, true);
    }

    protected function connection(): Connection
    {
        return static::resolveConnection($this->connectionName);
    }

    private function castAttribute(string $key, mixed $value): mixed
    {
        $type = $this->casts[$key] ?? null;

        if ($type === null || $value === null) {
            return $value;
        }

        return match ($type) {
            'int', 'integer' => (int) $value,
            'float', 'double' => (float) $value,
            'bool', 'boolean' => (bool) $value,
            'array', 'json' => is_string($value) ? json_decode($value, true) : $value,
            'datetime', 'date' => $value instanceof DateTimeInterface ? $value : new DateTimeImmutable((string) $value),
            default => $value,
        };
    }
}
