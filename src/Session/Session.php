<?php

declare(strict_types=1);

namespace SmileCore\Session;

/**
 * One request's session state.
 *
 * The id changes on login and privilege change (`regenerate()`) and the old id must be
 * discarded, which is what prevents session fixation (blueprint §13.1 no. 4).
 */
final class Session
{
    private bool $dirty = false;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        private string $id,
        private array $data = [],
        private readonly bool $isNew = true,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function isNew(): bool
    {
        return $this->isNew;
    }

    public function isDirty(): bool
    {
        return $this->dirty;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
        $this->dirty = true;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
        $this->dirty = true;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->data;
    }

    /**
     * New id, same data. Call on login and whenever privileges change.
     */
    public function regenerate(): void
    {
        $this->id = self::generateId();
        $this->dirty = true;
    }

    /**
     * New id and empty data. Call on logout or password change.
     */
    public function invalidate(): void
    {
        $this->data = [];
        $this->id = self::generateId();
        $this->dirty = true;
    }

    public static function generateId(): string
    {
        return bin2hex(random_bytes(20));
    }

    public function idIsValid(string $id): bool
    {
        return preg_match('/^[a-f0-9]{40}$/', $id) === 1;
    }
}
