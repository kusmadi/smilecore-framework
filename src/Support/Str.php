<?php

declare(strict_types=1);

namespace SmileCore\Support;

final class Str
{
    public static function snake(string $value): string
    {
        $value = preg_replace('/(?<!^)[A-Z]/', '_$0', $value) ?? $value;

        return strtolower($value);
    }

    /**
     * Minimal English pluralisation for table names: `guestbook_entry` → `guestbook_entries`.
     */
    public static function plural(string $value): string
    {
        if (preg_match('/[^aeiou]y$/', $value) === 1) {
            return substr($value, 0, -1) . 'ies';
        }

        if (preg_match('/(s|x|z|ch|sh)$/', $value) === 1) {
            return $value . 'es';
        }

        return $value . 's';
    }

    /**
     * Class name (with or without namespace) to table name: `App\Models\GuestbookEntry` → `guestbook_entries`.
     */
    public static function singular(string $value): string
    {
        if (preg_match('/[^aeiou]ies$/', $value) === 1) {
            return substr($value, 0, -3) . 'y';
        }

        if (preg_match('/(ss|x|z|ch|sh)es$/', $value) === 1) {
            return substr($value, 0, -2);
        }

        if (preg_match('/s$/', $value) === 1 && preg_match('/ss$/', $value) !== 1) {
            return substr($value, 0, -1);
        }

        return $value;
    }

    public static function tableName(string $class): string
    {
        return self::plural(self::snake(self::classBasename($class)));
    }

    public static function classBasename(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }

    /**
     * `guestbook_entry` / `guestbook-entry` → `GuestbookEntry`.
     */
    public static function studly(string $value): string
    {
        $value = str_replace(['-', '_'], ' ', $value);

        return str_replace(' ', '', ucwords($value));
    }
}
