<?php

declare(strict_types=1);

namespace SmileCore\Exception;

/**
 * Raised when required configuration or environment values are missing or invalid.
 *
 * The CLI maps this exception to exit code 3 (invalid environment/config).
 */
final class ConfigurationException extends SmileException
{
    /**
     * @param list<string> $problems
     */
    public static function withProblems(array $problems): self
    {
        return new self(
            "Konfigurasi tidak valid:\n - " . implode("\n - ", $problems),
        );
    }
}
