<?php

declare(strict_types=1);

namespace SmileCore\Database;

use Psr\Container\ContainerInterface;
use SmileCore\Database\Connection\Connection;
use SmileCore\Database\Connection\ConnectionManager;
use SmileCore\Database\Factory\Factory;
use SmileCore\Database\Migration\Migrator;
use SmileCore\Database\Orm\Model;
use SmileCore\Database\Schema\Schema;
use SmileCore\Database\Seeder\SeederRunner;
use SmileCore\Foundation\ServiceProvider;

/**
 * Binds the database layer and wires the static resolvers used by Model and Factory.
 */
final class DatabaseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $container = $this->app->container();

        $container->singleton(
            ConnectionManager::class,
            fn (): ConnectionManager => new ConnectionManager(
                (array) $this->app->config('database.connections', []),
                (string) $this->app->config('database.default', 'mysql'),
            ),
        );
        $container->singleton(
            Connection::class,
            static fn (ContainerInterface $c): Connection => $c->get(ConnectionManager::class)->connection(),
        );
        $container->singleton(
            Schema::class,
            static fn (ContainerInterface $c): Schema => new Schema($c->get(Connection::class)),
        );
        $container->singleton(
            Migrator::class,
            fn (ContainerInterface $c): Migrator => new Migrator(
                $c->get(Connection::class),
                $c->get(Schema::class),
                $this->app->paths()->database('migrations'),
            ),
        );
        $container->singleton(
            SeederRunner::class,
            static fn (ContainerInterface $c): SeederRunner => new SeederRunner($c),
        );

        $resolver = fn (?string $name = null): Connection => $this->app->container()
            ->get(ConnectionManager::class)
            ->connection($name);

        Model::setConnectionResolver($resolver);
        Factory::setConnectionResolver($resolver);
    }
}
