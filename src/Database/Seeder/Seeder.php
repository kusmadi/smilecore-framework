<?php

declare(strict_types=1);

namespace SmileCore\Database\Seeder;

/**
 * A seeder is a class with a `run()` method. Dependencies are constructor-injected through
 * the container by SeederRunner.
 */
abstract class Seeder
{
    abstract public function run(): void;
}
