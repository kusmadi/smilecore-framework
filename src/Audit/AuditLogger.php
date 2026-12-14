<?php

declare(strict_types=1);

namespace SmileCore\Audit;

use InvalidArgumentException;

/**
 * Records who did what, to which resource, with what result (blueprint §38).
 *
 * Secrets never reach a store: keys that look like credentials are replaced with
 * `[redacted]`, values are limited to scalars/arrays, nesting is capped, and long strings are
 * truncated. This is logging, not a forensic record of request bodies.
 */
final class AuditLogger
{
    /**
     * Substrings that mark a metadata key as secret (case-insensitive).
     *
     * @var list<string>
     */
    public const DEFAULT_REDACT = [
        'password',
        'passwd',
        'secret',
        'token',
        'api_key',
        'apikey',
        'authorization',
        'cookie',
        'session',
        'csrf',
        'private_key',
        'credit_card',
    ];

    private const MAX_DEPTH = 3;

    private const MAX_KEYS = 50;

    private const MAX_STRING = 500;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly AuditStore $store,
        private readonly array $config = [],
    ) {
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function record(
        string $action,
        ?string $resource = null,
        array $metadata = [],
        string $result = 'success',
        ?string $actor = null,
        ?string $ip = null,
    ): void {
        if (preg_match('/^[A-Za-z0-9_.\-]{1,120}$/', $action) !== 1) {
            throw new InvalidArgumentException(sprintf('Nama aksi audit "%s" tidak valid.', $action));
        }

        if (!in_array($result, ['success', 'failure', 'denied'], true)) {
            $result = 'failure';
        }

        $this->store->write([
            'actor' => $actor === null ? null : mb_substr($actor, 0, 120),
            'action' => $action,
            'resource' => $resource === null ? null : mb_substr($resource, 0, 191),
            'result' => $result,
            'ip' => $ip === null ? null : mb_substr($ip, 0, 45),
            'metadata' => $this->sanitize($metadata),
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    /**
     * @param array<string, mixed> $metadata
     *
     * @return array<string, mixed>
     */
    private function sanitize(array $metadata): array
    {
        return $this->sanitizeArray($metadata, 0);
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private function sanitizeArray(array $values, int $depth): array
    {
        $clean = [];
        $count = 0;

        foreach ($values as $key => $value) {
            if ($count >= self::MAX_KEYS) {
                break;
            }

            $count++;
            $safeKey = is_int($key) ? $key : $this->sanitizeKey((string) $key);

            if (is_string($key) && $this->isSecret($key)) {
                $clean[$safeKey] = '[redacted]';

                continue;
            }

            if (is_array($value)) {
                $clean[$safeKey] = $depth >= self::MAX_DEPTH ? '[max-depth]' : $this->sanitizeArray($value, $depth + 1);

                continue;
            }

            if (is_scalar($value) || $value === null) {
                $clean[$safeKey] = is_string($value) ? mb_substr($value, 0, self::MAX_STRING) : $value;

                continue;
            }

            $clean[$safeKey] = sprintf('[%s]', get_debug_type($value));
        }

        return $clean;
    }

    private function sanitizeKey(string $key): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_.\-]/', '_', $key) ?? 'key';

        return mb_substr($safe === '' ? 'key' : $safe, 0, 60);
    }

    private function isSecret(string $key): bool
    {
        /** @var list<string> $keys */
        $keys = is_array($this->config['redact'] ?? null) ? $this->config['redact'] : self::DEFAULT_REDACT;
        $lower = mb_strtolower($key);

        foreach ($keys as $needle) {
            if (is_string($needle) && $needle !== '' && str_contains($lower, mb_strtolower($needle))) {
                return true;
            }
        }

        return false;
    }
}
