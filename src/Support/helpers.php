<?php

declare(strict_types=1);

if (!function_exists('csp_nonce')) {
    /**
     * The current response's Content-Security-Policy nonce, for inline `<script>` tags.
     *
     * Set by SecurityHeaders; returns an empty string outside an HTTP request (CLI, tests
     * that render views directly), so templates can use it unconditionally.
     */
    function csp_nonce(): string
    {
        $nonce = $GLOBALS['__smile_csp_nonce'] ?? '';

        return is_string($nonce) ? $nonce : '';
    }
}

if (!function_exists('env')) {
    /**
     * Read an environment variable with light type casting, for use in config files.
     *
     * Supports `true`/`false`/`null`/`empty` literals and numeric strings. Real process
     * environment variables win over `.env` values because the loader used by the kernel
     * is immutable.
     */
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false) {
            return $default;
        }

        return match (strtolower((string) $value)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            'empty', '(empty)' => '',
            default => is_numeric($value) ? $value + 0 : $value,
        };
    }
}
