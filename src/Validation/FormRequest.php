<?php

declare(strict_types=1);

namespace SmileCore\Validation;

/**
 * Base class untuk kelas request di app/Requests.
 *
 * Turunan cukup mendefinisikan rules() (dan messages() bila perlu); validate() menjalankan
 * Validator dan melempar SmileCore\Validation\ValidationException saat gagal.
 */
abstract class FormRequest
{
    /**
     * @return array<string, string|list<string>>
     */
    abstract public function rules(): array;

    /**
     * Format key: "field.rule" atau "field"; nilai boleh memakai :attribute/:min/:max.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function validator(array $data): Validator
    {
        return Validator::make($data, $this->rules(), $this->messages());
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data): array
    {
        return $this->validator($data)->validate();
    }
}
