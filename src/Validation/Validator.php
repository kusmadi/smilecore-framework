<?php

declare(strict_types=1);

namespace SmileCore\Validation;

use SmileCore\Database\Connection\Connection;
use SmileCore\Database\Orm\Model;

/**
 * Validator input berbasis aturan string, mis. `required|string|max:150`.
 *
 * Aturan yang didukung: required, nullable, string, email, url, ip, integer, numeric,
 * boolean, array, date, json, in:a,b, not_in:a,b, regex:/pola/, min:n, max:n, between:a,b,
 * size:n, same:field, confirmed, unique:table,column[,ignoreId],
 * exists:table,column.
 *
 * `validated()` hanya mengembalikan field yang punya aturan dan memang ada di input.
 */
final class Validator
{
    /**
     * @var array<string, list<string>>
     */
    private array $errors = [];

    /**
     * @var array<string, mixed>
     */
    private array $validated = [];

    private bool $ran = false;

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|list<string>> $rules
     * @param array<string, string> $messages
     */
    private function __construct(
        private readonly array $data,
        private readonly array $rules,
        private readonly array $messages,
        private readonly ?Connection $connection,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|list<string>> $rules
     * @param array<string, string> $messages
     */
    public static function make(
        array $data,
        array $rules,
        array $messages = [],
        ?Connection $connection = null,
    ): self {
        return new self($data, $rules, $messages, $connection);
    }

    public function fails(): bool
    {
        $this->run();

        return $this->errors !== [];
    }

    public function passes(): bool
    {
        return !$this->fails();
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        $this->run();

        return $this->errors;
    }

    /**
     * Field yang lolos validasi, hanya untuk field yang didefinisikan di rules dan ada
     * di data input.
     *
     * @return array<string, mixed>
     */
    public function validated(): array
    {
        $this->run();

        return $this->validated;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(): array
    {
        $this->run();

        if ($this->errors !== []) {
            throw ValidationException::withErrors($this->errors);
        }

        return $this->validated;
    }

    private function run(): void
    {
        if ($this->ran) {
            return;
        }

        $this->ran = true;
        $this->errors = [];
        $this->validated = [];

        foreach ($this->rules as $field => $definition) {
            if (!is_string($field) || $field === '') {
                continue;
            }

            $rules = is_array($definition) ? array_values($definition) : explode('|', (string) $definition);
            $rules = array_values(array_filter(array_map('trim', $rules), static fn (string $rule): bool => $rule !== ''));
            $nullable = in_array('nullable', $rules, true);
            $present = array_key_exists($field, $this->data);
            $value = $present ? $this->data[$field] : null;

            $isEmpty = $value === null || (is_string($value) && trim($value) === '') || $value === [];

            if ($isEmpty) {
                if (in_array('required', $rules, true)) {
                    $this->addError($field, 'required', $rules);
                } elseif ($present && $nullable) {
                    $this->validated[$field] = null;
                }

                continue;
            }

            $failed = false;

            foreach ($rules as $rule) {
                if ($rule === 'required' || $rule === 'nullable') {
                    continue;
                }

                if ($rule === 'required_if') {
                    continue;
                }

                if (in_array($rule, ['string', 'email', 'url', 'ip', 'integer', 'numeric', 'boolean', 'array', 'date', 'json'], true)) {
                    if (!$this->checkType($rule, $value)) {
                        $this->addError($field, $rule, $rules);
                        $failed = true;

                        break;
                    }

                    continue;
                }

                if (in_array($rule, ['same', 'confirmed'], true) || str_starts_with($rule, 'same:') || str_starts_with($rule, 'confirmed:')) {
                    if (!$this->checkComparison($field, $rule, $value)) {
                        $this->addError($field, $this->ruleName($rule), $rules);
                        $failed = true;

                        break;
                    }

                    continue;
                }

                if (str_starts_with($rule, 'in:') || str_starts_with($rule, 'not_in:')) {
                    $name = str_starts_with($rule, 'in:') ? 'in' : 'not_in';
                    $allowed = explode(',', substr($rule, strlen($name) + 1));
                    $in = in_array(is_scalar($value) ? (string) $value : $value, $allowed, true);

                    if (($name === 'in' && !$in) || ($name === 'not_in' && $in)) {
                        $this->addError($field, $name, $rules, ['value' => (string) $value]);
                        $failed = true;

                        break;
                    }

                    continue;
                }

                if (preg_match('/^(min|max|size|between):(.+)$/', $rule, $matches) === 1) {
                    if (!$this->checkSize($value, $matches[1], $matches[2])) {
                        $this->addError($field, $matches[1], $rules, $this->sizeParameters($matches[2]));
                        $failed = true;

                        break;
                    }

                    continue;
                }

                if (str_starts_with($rule, 'regex:')) {
                    $pattern = substr($rule, 6);

                    if (@preg_match($pattern, is_scalar($value) ? (string) $value : '') !== 1) {
                        $this->addError($field, 'regex', $rules);
                        $failed = true;

                        break;
                    }

                    continue;
                }

                if (str_starts_with($rule, 'unique:') || str_starts_with($rule, 'exists:')) {
                    $name = str_starts_with($rule, 'unique:') ? 'unique' : 'exists';

                    if (!$this->checkDatabase($name, substr($rule, strlen($name) + 1), $value)) {
                        $this->addError($field, $name, $rules);
                        $failed = true;

                        break;
                    }

                    continue;
                }

                // Aturan yang tidak dikenal tidak boleh membuat input lolos diam-diam.
                $this->addError($field, 'unknown', $rules, ['rule' => $rule]);
                $failed = true;

                break;
            }

            if (!$failed) {
                $this->validated[$field] = $value;
            }
        }
    }

    private function checkType(string $rule, mixed $value): bool
    {
        return match ($rule) {
            'string' => is_string($value),
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'url' => is_string($value) && filter_var($value, FILTER_VALIDATE_URL) !== false,
            'ip' => is_string($value) && filter_var($value, FILTER_VALIDATE_IP) !== false,
            'integer' => is_int($value) || (is_string($value) && filter_var($value, FILTER_VALIDATE_INT) !== false),
            'numeric' => is_numeric($value),
            'boolean' => in_array($value, [true, false, 1, 0, '1', '0'], true),
            'array' => is_array($value),
            'date' => is_string($value) && strtotime($value) !== false,
            'json' => is_array($value) || (is_string($value) && json_validate($value)),
            default => false,
        };
    }

    private function checkComparison(string $field, string $rule, mixed $value): bool
    {
        if ($rule === 'same' || $rule === 'confirmed' || $rule === 'same:' || $rule === 'confirmed:') {
            $other = $rule === 'confirmed' || $rule === 'confirmed:' ? $field . '_confirmation' : null;
        } else {
            $other = substr($rule, strpos($rule, ':') + 1);
        }

        if ($other === null || $other === '') {
            return false;
        }

        $otherValue = $rule === 'confirmed' || str_starts_with($rule, 'confirmed:')
            ? ($this->data[$other] ?? null)
            : ($this->data[$other] ?? null);

        return $otherValue !== null && (string) $otherValue === (string) $value;
    }

    private function checkSize(mixed $value, string $rule, string $parameter): bool
    {
        $size = $this->measure($value);

        return match ($rule) {
            'min' => $size !== null && $size >= (float) $parameter,
            'max' => $size !== null && $size <= (float) $parameter,
            'size' => $size !== null && $size === (float) $parameter,
            'between' => $this->between($size, $parameter),
            default => false,
        };
    }

    private function between(?float $size, string $parameter): bool
    {
        $bounds = explode(',', $parameter, 2);

        if ($size === null || count($bounds) !== 2 || !is_numeric($bounds[0]) || !is_numeric($bounds[1])) {
            return false;
        }

        return $size >= (float) $bounds[0] && $size <= (float) $bounds[1];
    }

    private function measure(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value)) {
            return is_numeric($value) ? (float) $value : (float) mb_strlen($value);
        }

        if (is_array($value)) {
            return (float) count($value);
        }

        return null;
    }

    private function checkDatabase(string $rule, string $spec, mixed $value): bool
    {
        $parts = explode(',', $spec);
        $table = trim($parts[0] ?? '');
        $column = trim($parts[1] ?? '');

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) !== 1 || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            return false;
        }

        $connection = $this->connection ?? Model::resolveConnection();
        $query = $connection->table($table)->where($column, $value);

        if ($rule === 'exists') {
            return $query->exists();
        }

        $ignoreId = trim($parts[2] ?? '');

        if ($ignoreId !== '') {
            if (preg_match('/^[0-9]+$/', $ignoreId) !== 1) {
                return false;
            }

            $query->where('id', '!=', (int) $ignoreId);
        }

        return !$query->exists();
    }

    /**
     * @param list<string> $rules
     * @param array<string, string> $parameters
     */
    private function addError(string $field, string $rule, array $rules, array $parameters = []): void
    {
        $key = $field . '.' . $rule;
        $template = $this->messages[$key] ?? $this->messages[$field] ?? $this->defaultMessage($field, $rule);
        $replace = ['{attribute}' => $field, ':attribute' => $field];

        foreach ($parameters as $name => $value) {
            $replace['{' . $name . '}'] = $value;
            $replace[':' . $name] = $value;
        }

        $message = strtr($template, $replace);

        if ($message === '' || (str_contains($message, '{') && str_contains($message, '}'))) {
            $message = $this->defaultMessage($field, $rule);
        }

        $this->errors[$field][] = $message;
    }

    private function ruleName(string $rule): string
    {
        $position = strpos($rule, ':');

        return $position === false ? $rule : substr($rule, 0, $position);
    }

    /**
     * @return array<string, string>
     */
    private function sizeParameters(string $parameter): array
    {
        if (str_contains($parameter, ',')) {
            $parts = explode(',', $parameter, 2);

            return ['min' => $parts[0], 'max' => $parts[1], 'value' => $parameter];
        }

        return ['value' => $parameter, 'size' => $parameter, 'max' => $parameter, 'min' => $parameter];
    }

    private function defaultMessage(string $field, string $rule): string
    {
        return match ($rule) {
            'required' => sprintf('%s wajib diisi.', $field),
            'string' => sprintf('%s harus berupa teks.', $field),
            'email' => sprintf('%s harus berupa alamat email yang valid.', $field),
            'url' => sprintf('%s harus berupa URL yang valid.', $field),
            'ip' => sprintf('%s harus berupa alamat IP yang valid.', $field),
            'integer' => sprintf('%s harus berupa angka bulat.', $field),
            'numeric' => sprintf('%s harus berupa angka.', $field),
            'boolean' => sprintf('%s harus ya atau tidak.', $field),
            'array' => sprintf('%s harus berupa array.', $field),
            'date' => sprintf('%s harus berupa tanggal yang valid.', $field),
            'json' => sprintf('%s harus berisi JSON yang valid.', $field),
            'in', 'not_in' => sprintf('%s tidak termasuk pilihan yang sah.', $field),
            'min' => sprintf('%s tidak memenuhi nilai minimum.', $field),
            'max' => sprintf('%s melebihi batas maksimum.', $field),
            'size' => sprintf('%s tidak sesuai ukuran yang diminta.', $field),
            'between' => sprintf('%s harus di antara batas yang diizinkan.', $field),
            'same', 'confirmed' => sprintf('%s tidak cocok dengan konfirmasinya.', $field),
            'regex' => sprintf('%s formatnya tidak valid.', $field),
            'unique' => sprintf('%s sudah dipakai.', $field),
            'exists' => sprintf('%s tidak ditemukan.', $field),
            'unknown' => sprintf('Aturan validasi untuk %s tidak dikenal.', $field),
            default => sprintf('%s tidak valid.', $field),
        };
    }
}
