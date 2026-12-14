<?php

declare(strict_types=1);

namespace SmileCore\Database\Migration;

use SmileCore\Database\Schema\Schema;

/**
 * A migration file returns an anonymous subclass:
 *
 * ```php
 * return new class extends Migration {
 *     public function up(Schema $schema): void { ... }
 *     public function down(Schema $schema): void { ... }
 * };
 * ```
 */
abstract class Migration
{
    abstract public function up(Schema $schema): void;

    public function down(Schema $schema): void
    {
        // Opsional: migration yang tidak dapat dibalik tidak perlu mengisi ini.
    }
}
