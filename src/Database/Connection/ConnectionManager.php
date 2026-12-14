<?php

declare(strict_types=1);

namespace SmileCore\Database\Connection;

use SmileCore\Exception\ConfigurationException;

/**
 * Resolves named connections from `config/database.php` and caches them per process.
 */
final class ConnectionManager
{
    /**
     * @var array<string, Connection>
     */
    private array $resolved = [];

    /**
     * @param array<string, array<string, mixed>> $connections
     */
    public function __construct(
        private readonly array $connections,
        private readonly string $default = 'mysql',
    ) {
    }

    public function connection(?string $name = null): Connection
    {
        $name = $name ?? $this->default;

        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }

        $config = $this->connections[$name] ?? null;

        if (!is_array($config)) {
            throw new ConfigurationException(sprintf(
                'Koneksi database "%s" tidak dikonfigurasi di config/database.php.',
                $name,
            ));
        }

        $connection = new Connection($config, $name);
        $this->resolved[$name] = $connection;

        return $connection;
    }

    public function defaultName(): string
    {
        return $this->default;
    }
}
