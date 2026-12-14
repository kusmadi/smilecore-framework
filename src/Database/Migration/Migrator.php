<?php

declare(strict_types=1);

namespace SmileCore\Database\Migration;

use SmileCore\Database\Connection\Connection;
use SmileCore\Database\Schema\Blueprint;
use SmileCore\Database\Schema\Schema;
use SmileCore\Exception\SmileException;

/**
 * Runs migration files in filename order and records them in the `migrations` table.
 *
 * MySQL commits DDL implicitly, so a failed migration cannot be rolled back as a whole; the
 * migrator stops at the first failure and reports exactly which file failed.
 */
final class Migrator
{
    public const REPOSITORY = 'migrations';

    public function __construct(
        private readonly Connection $connection,
        private readonly Schema $schema,
        private readonly string $path,
    ) {
    }

    /**
     * @return list<string> applied migration names
     */
    public function run(): array
    {
        $this->ensureRepository();

        $ran = $this->ranMigrations();
        $batch = $this->nextBatch();
        $applied = [];

        foreach ($this->files() as $name => $file) {
            if (in_array($name, $ran, true)) {
                continue;
            }

            $migration = $this->load($file, $name);
            $migration->up($this->schema);

            $this->connection->table(self::REPOSITORY)->insert([
                'migration' => $name,
                'batch' => $batch,
                'ran_at' => gmdate('Y-m-d H:i:s'),
            ]);

            $applied[] = $name;
        }

        return $applied;
    }

    /**
     * Rolls back the last N migrations (newest first).
     *
     * @return list<string> rolled back migration names
     */
    public function rollback(int $steps = 1): array
    {
        $this->ensureRepository();

        $rows = $this->connection->table(self::REPOSITORY)
            ->orderBy('id', 'desc')
            ->limit(max(1, $steps))
            ->get();

        $rolledBack = [];

        foreach ($rows as $row) {
            $name = (string) $row['migration'];
            $file = $this->path . '/' . $name . '.php';

            if (is_file($file)) {
                $this->load($file, $name)->down($this->schema);
            }

            $this->connection->table(self::REPOSITORY)->where('migration', $name)->delete();
            $rolledBack[] = $name;
        }

        return $rolledBack;
    }

    /**
     * @return list<string>
     */
    public function pending(): array
    {
        $this->ensureRepository();
        $ran = $this->ranMigrations();

        return array_values(array_filter(
            array_keys($this->files()),
            static fn (string $name): bool => !in_array($name, $ran, true),
        ));
    }

    /**
     * @return list<array{migration: string, batch: int|null}>
     */
    public function status(): array
    {
        $this->ensureRepository();

        $batches = [];

        foreach ($this->connection->table(self::REPOSITORY)->orderBy('id')->get() as $row) {
            $batches[(string) $row['migration']] = (int) $row['batch'];
        }

        $status = [];

        foreach (array_keys($this->files()) as $name) {
            $status[] = ['migration' => $name, 'batch' => $batches[$name] ?? null];
        }

        return $status;
    }

    public function ensureRepository(): void
    {
        if ($this->schema->hasTable(self::REPOSITORY)) {
            return;
        }

        $this->schema->create(self::REPOSITORY, static function (Blueprint $table): void {
            $table->id();
            $table->string('migration', 255)->unique();
            $table->integer('batch');
            $table->dateTime('ran_at');
        });
    }

    /**
     * @return array<string, string> name => path, in filename order
     */
    public function files(): array
    {
        $files = [];
        $paths = glob(rtrim($this->path, '/') . '/*.php') ?: [];
        sort($paths);

        foreach ($paths as $path) {
            $files[basename($path, '.php')] = $path;
        }

        return $files;
    }

    private function load(string $file, string $name): Migration
    {
        $migration = (static function (string $path): mixed {
            return require $path;
        })($file);

        if (!$migration instanceof Migration) {
            throw new SmileException(sprintf(
                'Migration "%s" harus mengembalikan instance %s.',
                $name,
                Migration::class,
            ));
        }

        return $migration;
    }

    /**
     * @return list<string>
     */
    private function ranMigrations(): array
    {
        /** @var list<mixed> $names */
        $names = $this->connection->table(self::REPOSITORY)->pluck('migration');

        return array_values(array_map(static fn (mixed $name): string => (string) $name, $names));
    }

    private function nextBatch(): int
    {
        $row = $this->connection->selectOne(
            'select max(batch) as aggregate from ' . self::REPOSITORY,
        );

        return (int) ($row['aggregate'] ?? 0) + 1;
    }
}
