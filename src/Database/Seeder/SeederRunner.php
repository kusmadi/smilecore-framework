<?php

declare(strict_types=1);

namespace SmileCore\Database\Seeder;

use Psr\Container\ContainerInterface;
use SmileCore\Exception\SmileException;

final class SeederRunner
{
    public function __construct(private readonly ContainerInterface $container)
    {
    }

    public function run(string $class): void
    {
        if (!class_exists($class)) {
            throw new SmileException(sprintf('Seeder "%s" tidak ditemukan.', $class));
        }

        $seeder = $this->container->get($class);

        if (!$seeder instanceof Seeder) {
            throw new SmileException(sprintf('Seeder "%s" harus extends %s.', $class, Seeder::class));
        }

        $seeder->run();
    }
}
