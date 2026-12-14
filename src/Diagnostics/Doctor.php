<?php

declare(strict_types=1);

namespace SmileCore\Diagnostics;

use SmileCore\Database\Connection\ConnectionManager;
use SmileCore\Foundation\Application;
use Throwable;

/**
 * Environment diagnostics backing `php smile doctor`.
 *
 * Checks mirror blueprint §5.2 and §13.3: missing required extensions, an absent APP_KEY,
 * or a non-writable storage directory are FAIL (exit code 8), while missing optional
 * extensions and a missing .env are WARN.
 */
final class Doctor
{
    /**
     * @var list<string>
     */
    public const REQUIRED_EXTENSIONS = [
        'pdo',
        'pdo_mysql',
        'mbstring',
        'json',
        'openssl',
        'fileinfo',
        'session',
        'hash',
        'filter',
        'ctype',
        'tokenizer',
    ];

    /**
     * @var list<string>
     */
    public const OPTIONAL_EXTENSIONS = [
        'intl',
        'gd',
        'zip',
        'curl',
        'pcntl',
    ];

    public function __construct(private readonly Application $app)
    {
    }

    public function run(): Report
    {
        $checks = [
            $this->phpVersion(),
            $this->requiredExtensions(),
            $this->optionalExtensions(),
            $this->applicationKey(),
            $this->environment(),
            $this->envFile(),
            $this->applicationConfig(),
            $this->database(),
            $this->writable('storage/', $this->app->paths()->storage()),
            $this->writable('bootstrap/cache/', $this->app->paths()->cache()),
        ];

        return new Report(array_values(array_filter(
            $checks,
            static fn (?Check $check): bool => $check instanceof Check,
        )));
    }

    private function phpVersion(): Check
    {
        $ok = version_compare(PHP_VERSION, Application::MINIMUM_PHP, '>=');

        return new Check(
            'PHP >= ' . Application::MINIMUM_PHP,
            $ok ? DiagnosticStatus::Ok : DiagnosticStatus::Fail,
            'Terpasang PHP ' . PHP_VERSION,
        );
    }

    private function requiredExtensions(): Check
    {
        $missing = array_values(array_filter(
            self::REQUIRED_EXTENSIONS,
            static fn (string $extension): bool => !extension_loaded($extension),
        ));

        if ($missing === []) {
            return new Check(
                'Ekstensi wajib',
                DiagnosticStatus::Ok,
                count(self::REQUIRED_EXTENSIONS) . ' ekstensi tersedia',
            );
        }

        return new Check(
            'Ekstensi wajib',
            DiagnosticStatus::Fail,
            'Tidak tersedia: ' . implode(', ', $missing),
        );
    }

    private function optionalExtensions(): Check
    {
        $missing = array_values(array_filter(
            self::OPTIONAL_EXTENSIONS,
            static fn (string $extension): bool => !extension_loaded($extension),
        ));

        if ($missing === []) {
            return new Check('Ekstensi opsional', DiagnosticStatus::Ok, 'Semua tersedia');
        }

        return new Check(
            'Ekstensi opsional',
            DiagnosticStatus::Warn,
            'Tidak tersedia: ' . implode(', ', $missing) . ' (fitur terkait nonaktif)',
        );
    }

    private function applicationKey(): Check
    {
        $key = (string) $this->app->config('app.key', '');

        if ($key === '') {
            return new Check(
                'APP_KEY',
                DiagnosticStatus::Fail,
                'Kosong — aplikasi tidak dapat mengenkripsi data. Set APP_KEY minimal 32 karakter.',
            );
        }

        if (strlen($key) < 32) {
            return new Check('APP_KEY', DiagnosticStatus::Warn, 'Hanya ' . strlen($key) . ' karakter, minimal 32.');
        }

        return new Check('APP_KEY', DiagnosticStatus::Ok, 'Terisi (' . strlen($key) . ' karakter)');
    }

    private function environment(): Check
    {
        $environment = $this->app->environment();
        $valid = in_array($environment, Application::ENVIRONMENTS, true);

        if (!$valid) {
            return new Check('APP_ENV', DiagnosticStatus::Fail, 'Nilai tidak dikenal: "' . $environment . '"');
        }

        if ($this->app->isProduction() && (bool) $this->app->config('app.debug', false) === true) {
            return new Check('APP_ENV', DiagnosticStatus::Warn, 'production dengan APP_DEBUG=true — debug dipaksa mati oleh kernel');
        }

        return new Check('APP_ENV', DiagnosticStatus::Ok, $environment);
    }

    private function envFile(): Check
    {
        $file = $this->app->paths()->base('.env');

        return is_file($file)
            ? new Check('.env', DiagnosticStatus::Ok, 'Ditemukan')
            : new Check('.env', DiagnosticStatus::Warn, 'Tidak ada — nilai diambil dari environment proses');
    }

    private function applicationConfig(): Check
    {
        $name = $this->app->config('app.name', '');

        if (!is_string($name) || $name === '') {
            return new Check('Konfigurasi aplikasi', DiagnosticStatus::Fail, 'app.name kosong');
        }

        return new Check('Konfigurasi aplikasi', DiagnosticStatus::Ok, $name . ' (SmileCore ' . $this->app->version() . ')');
    }

    /**
     * The database is WARN, never FAIL: a project stays usable before its database exists,
     * and `smile doctor` must still exit 0 for a fresh skeleton.
     */
    private function database(): ?Check
    {
        if ($this->app->config('database.connections') === null) {
            return null;
        }

        $container = $this->app->container();

        if (!$container->has(ConnectionManager::class)) {
            return new Check('Database', DiagnosticStatus::Warn, 'DatabaseServiceProvider tidak terdaftar');
        }

        try {
            $manager = $container->get(ConnectionManager::class);
            $connection = $manager->connection();
            $connection->selectOne('select 1 as ok');

            return new Check(
                'Database (' . $manager->defaultName() . ')',
                DiagnosticStatus::Ok,
                'Terhubung ke ' . $connection->database(),
            );
        } catch (Throwable $exception) {
            return new Check(
                'Database',
                DiagnosticStatus::Warn,
                'Tidak terhubung: ' . $exception->getMessage() . ' — buat database lalu jalankan php smile migrate.',
            );
        }
    }

    private function writable(string $label, string $path): Check
    {
        if (!is_dir($path)) {
            return new Check($label . ' writable', DiagnosticStatus::Fail, 'Direktori tidak ada: ' . $path);
        }

        if (!is_writable($path)) {
            return new Check($label . ' writable', DiagnosticStatus::Fail, 'Tidak dapat ditulis: ' . $path);
        }

        return new Check($label . ' writable', DiagnosticStatus::Ok, $path);
    }
}
