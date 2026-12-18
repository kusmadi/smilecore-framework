<?php

declare(strict_types=1);

namespace SmileCore\Validation;

use SmileCore\Exception\SmileException;

/**
 * Carries field errors from an application validator to the HTTP layer.
 *
 * Thrown by `Validator`/`FormRequest` and other application validators; this exception
 * defines the contract so web and API responses stay consistent.
 */
final class ValidationException extends SmileException
{
    /**
     * @param array<string, list<string>> $errors field => messages
     */
    public function __construct(
        public readonly array $errors,
        string $message = 'Data yang dikirim tidak valid.',
    ) {
        parent::__construct($message, 422);
    }

    /**
     * @param array<string, string|list<string>> $errors
     */
    public static function withErrors(array $errors, string $message = 'Data yang dikirim tidak valid.'): self
    {
        $normalized = [];

        foreach ($errors as $field => $messages) {
            $normalized[$field] = is_array($messages) ? array_values($messages) : [$messages];
        }

        return new self($normalized, $message);
    }
}
