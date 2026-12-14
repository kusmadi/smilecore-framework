<?php

declare(strict_types=1);

namespace SmileCore\Queue;

use Psr\Container\ContainerInterface;
use SmileCore\Database\Connection\Connection;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Foundation\ServiceProvider;

/**
 * Binds the queue from `config/queue.php`. `sync` is the default; `database` opts into a
 * durable queue and the `jobs` / `failed_jobs` tables.
 */
final class QueueServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $container = $this->app->container();

        $container->singleton(QueueDriver::class, function (ContainerInterface $c): QueueDriver {
            $connection = $this->connectionConfig();
            $driver = $connection['driver'] ?? 'sync';

            return match ($driver) {
                'sync' => new SyncQueueDriver(),
                'array' => new ArrayQueueDriver($this->intValue($connection, 'stale_after', 300)),
                'database' => new DatabaseQueueDriver(
                    $c->get(Connection::class),
                    $this->stringValue($connection, 'table', 'jobs'),
                    $this->stringValue($connection, 'failed_table', 'failed_jobs'),
                    $this->intValue($connection, 'stale_after', 300),
                ),
                default => throw new ConfigurationException(sprintf(
                    'Driver queue "%s" tidak dikenal. Gunakan "sync", "array", atau "database".',
                    is_scalar($driver) ? (string) $driver : get_debug_type($driver),
                )),
            };
        });

        $container->singleton(QueueManager::class, function (ContainerInterface $c): QueueManager {
            $driver = $c->get(QueueDriver::class);

            if (!$driver instanceof QueueDriver) {
                throw new ConfigurationException('Binding QueueDriver tidak valid.');
            }

            return new QueueManager(
                $driver,
                $this->stringValue($this->config(), 'default_queue', 'default'),
                max(1, $this->intValue($this->config(), 'max_attempts', 3)),
                max(0, $this->intValue($this->config(), 'retry_after', 60)),
            );
        });

        $container->singleton(Worker::class, static function (ContainerInterface $c): Worker {
            $manager = $c->get(QueueManager::class);

            if (!$manager instanceof QueueManager) {
                throw new ConfigurationException('Binding QueueManager tidak valid.');
            }

            return new Worker($manager);
        });
    }

    public function boot(): void
    {
        $manager = $this->app->container()->get(QueueManager::class);

        if (!$manager instanceof QueueManager) {
            throw new ConfigurationException('Binding QueueManager tidak valid.');
        }

        Queue::useManager($manager);
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return (array) $this->app->config('queue', []);
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionConfig(): array
    {
        $config = $this->config();
        $default = $this->stringValue($config, 'default', 'sync');
        $connections = $config['connections'] ?? [];
        $connection = is_array($connections) ? ($connections[$default] ?? null) : null;

        if (!is_array($connection)) {
            throw new ConfigurationException(sprintf('queue.connections.%s tidak terdefinisi di config/queue.php.', $default));
        }

        return $connection;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function stringValue(array $values, string $key, string $default): string
    {
        $value = $values[$key] ?? $default;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function intValue(array $values, string $key, int $default): int
    {
        $value = $values[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }
}
