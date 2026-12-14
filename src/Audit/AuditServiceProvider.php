<?php

declare(strict_types=1);

namespace SmileCore\Audit;

use Psr\Container\ContainerInterface;
use SmileCore\Database\Connection\Connection;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Foundation\ServiceProvider;

/**
 * Binds audit logging. `audit.driver` selects `file` (default) or `database`.
 */
final class AuditServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $container = $this->app->container();
        $config = (array) $this->app->config('audit', []);

        $container->singleton(
            AuditStore::class,
            function (ContainerInterface $c) use ($config): AuditStore {
                $driver = $config['driver'] ?? 'file';

                return match ($driver) {
                    'file' => new FileAuditStore($this->auditPath($config)),
                    'database' => new DatabaseAuditStore(
                        $c->get(Connection::class),
                        $this->table($config),
                    ),
                    default => throw new ConfigurationException(sprintf(
                        'Driver audit "%s" tidak dikenal. Gunakan "file" atau "database".',
                        is_scalar($driver) ? (string) $driver : get_debug_type($driver),
                    )),
                };
            },
        );
        $container->singleton(
            AuditLogger::class,
            static fn (ContainerInterface $c): AuditLogger => new AuditLogger(
                $c->get(AuditStore::class),
                $config,
            ),
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    private function auditPath(array $config): string
    {
        $path = $config['path'] ?? 'storage/logs/audit.log';

        if (!is_string($path) || $path === '' || str_contains($path, '..')) {
            throw new ConfigurationException('audit.path harus path relatif di dalam proyek.');
        }

        return str_starts_with($path, '/')
            ? $path
            : rtrim($this->app->basePath(), '/') . '/' . ltrim($path, '/');
    }

    /**
     * @param array<string, mixed> $config
     */
    private function table(array $config): string
    {
        $table = $config['table'] ?? 'audit_logs';

        return is_string($table) && $table !== '' ? $table : 'audit_logs';
    }
}
