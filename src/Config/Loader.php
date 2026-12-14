<?php

declare(strict_types=1);

namespace SmileCore\Config;

use SmileCore\Exception\ConfigurationException;

/**
 * Loads every `config/*.php` file into one array keyed by file name.
 *
 * Files must return an array. A file that returns anything else fails the boot instead of
 * being silently ignored, so configuration mistakes surface immediately.
 */
final class Loader
{
    /**
     * @return array<string, mixed>
     */
    public function load(string $directory): array
    {
        if (!is_dir($directory)) {
            throw new ConfigurationException(sprintf('Direktori konfigurasi "%s" tidak ditemukan.', $directory));
        }

        $files = glob(rtrim($directory, '/') . '/*.php') ?: [];
        sort($files);

        $loaded = [];

        foreach ($files as $file) {
            $key = basename($file, '.php');
            $values = $this->requireFile($file, $key);

            $loaded[$key] = $values;
        }

        return $loaded;
    }

    /**
     * @return array<string, mixed>
     */
    private function requireFile(string $file, string $key): array
    {
        /** @psalm-suppress UnresolvableInclude */
        $values = require $file;

        if (!is_array($values)) {
            throw new ConfigurationException(sprintf(
                'File konfigurasi "%s" harus mengembalikan array, mendapat %s.',
                $file,
                get_debug_type($values),
            ));
        }

        /** @var array<string, mixed> $values */
        return $values;
    }
}
