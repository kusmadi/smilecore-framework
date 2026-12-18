<?php

declare(strict_types=1);

namespace SmileCore\Theme;

use SmileCore\Exception\SmileException;

/**
 * Mengelola tema aplikasi di direktori `themes/` tanpa menyentuh controller, service, atau
 * skema database. File yang sudah diubah developer tidak ditimpa saat update/install dan
 * tidak dihapus saat remove kecuali `$force` diminta.
 *
 * Metadata tiap tema disimpan di `themes/<nama>/theme.json` berisi versi, hash file hasil
 * install, dan hash salinan aset publik di `public/themes/<nama>/`.
 */
final class ThemeManager
{
    public function __construct(private readonly string $basePath)
    {
    }

    public function root(): string
    {
        return rtrim($this->basePath, '/') . '/themes';
    }

    /**
     * @return list<string>
     */
    public function installed(): array
    {
        $root = $this->root();

        if (!is_dir($root)) {
            return [];
        }

        $names = [];

        foreach (scandir($root) ?: [] as $entry) {
            if ($entry[0] === '.' || !is_file($root . '/' . $entry . '/theme.json')) {
                continue;
            }

            $names[] = $entry;
        }

        sort($names);

        return $names;
    }

    public function current(): ?string
    {
        $file = $this->root() . '/.active';

        if (!is_file($file)) {
            return null;
        }

        $name = trim((string) @file_get_contents($file));

        return $name !== '' && in_array($name, $this->installed(), true) ? $name : null;
    }

    public function activate(string $name): void
    {
        $this->assertName($name);

        if (!in_array($name, $this->installed(), true)) {
            throw new SmileException(sprintf('Tema "%s" belum terpasang.', $name));
        }

        $root = $this->root();
        $this->ensureDirectory($root);

        if (@file_put_contents($root . '/.active', $name . "\n", LOCK_EX) === false) {
            throw new SmileException('Tema aktif tidak dapat disimpan.');
        }

        @chmod($root . '/.active', 0640);
    }

    /**
     * @return string|null Lokasi tema bawaan `aurora` bila package tersedia.
     */
    public function bundled(string $name): ?string
    {
        $this->assertName($name);

        if ($name !== 'aurora') {
            return null;
        }

        $candidates = [
            rtrim($this->basePath, '/') . '/vendor/smilecore/theme-aurora',
            dirname(__DIR__, 4) . '/packages/theme-aurora',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate . '/dist/manifest.json')) {
                $resolved = realpath($candidate);

                return $resolved === false ? null : $resolved;
            }
        }

        return null;
    }

    /**
     * @return array{written: list<string>, skipped: list<string>, preserved: list<string>}
     */
    public function install(string $name, string $sourcePath, bool $force = false): array
    {
        $this->assertName($name);
        $source = realpath($sourcePath);

        if ($source === false || !is_dir($source)) {
            throw new SmileException(sprintf('Sumber tema "%s" tidak ditemukan.', $name));
        }

        $themeDirectory = $this->root() . '/' . $name;
        $this->ensureDirectory($themeDirectory);
        $metadata = $this->readMetadata($name);
        $sourceFiles = $this->collectSourceFiles($source);
        $sourceMeta = $this->readSourceMetadata($source, $name);
        $hashes = is_array($metadata['files'] ?? null) ? $metadata['files'] : [];
        $publicHashes = is_array($metadata['public'] ?? null) ? $metadata['public'] : [];
        $written = [];
        $skipped = [];
        $preserved = [];

        foreach ($sourceFiles as $relative => $absolute) {
            $contents = @file_get_contents($absolute);

            if (!is_string($contents)) {
                throw new SmileException(sprintf('File tema "%s" tidak dapat dibaca.', $relative));
            }

            $target = $themeDirectory . '/' . $relative;
            $targetHash = is_file($target) ? hash_file('sha256', $target) : null;
            $newHash = hash('sha256', $contents);
            $knownHash = is_string($hashes[$relative] ?? null) ? (string) $hashes[$relative] : null;
            $modified = $targetHash !== null && $knownHash !== null && $targetHash !== $knownHash;

            if ($targetHash === $newHash) {
                $skipped[] = $relative;
                $hashes[$relative] = $newHash;
                continue;
            }

            if ($modified && !$force) {
                $preserved[] = $relative;
                continue;
            }

            if ($modified) {
                @copy($target, $target . '.bak');
            }

            $this->writeFile($target, $contents);
            $written[] = $relative;
            $hashes[$relative] = $newHash;
        }

        foreach ($sourceFiles as $relative => $absolute) {
            if (!str_starts_with($relative, 'assets/')) {
                continue;
            }

            $publicRelative = substr($relative, strlen('assets/'));
            $contents = @file_get_contents($absolute);

            if (!is_string($contents)) {
                continue;
            }

            $target = rtrim($this->basePath, '/') . '/public/themes/' . $name . '/' . $publicRelative;
            $targetHash = is_file($target) ? hash_file('sha256', $target) : null;
            $newHash = hash('sha256', $contents);
            $knownHash = is_string($publicHashes[$publicRelative] ?? null) ? (string) $publicHashes[$publicRelative] : null;
            $modified = $targetHash !== null && $knownHash !== null && $targetHash !== $knownHash;

            if ($targetHash === $newHash) {
                $publicHashes[$publicRelative] = $newHash;
                continue;
            }

            if ($modified && !$force) {
                $preserved[] = 'public/themes/' . $name . '/' . $publicRelative;
                continue;
            }

            if ($modified) {
                @copy($target, $target . '.bak');
            }

            $this->writeFile($target, $contents);
            $publicHashes[$publicRelative] = $newHash;
        }

        $metadata = [
            'name' => $name,
            'version' => $sourceMeta['version'],
            'description' => $sourceMeta['description'],
            'source' => $source,
            'installed_at' => gmdate('c'),
            'files' => $hashes,
            'public' => $publicHashes,
        ];
        $this->writeMetadata($name, $metadata);

        if ($this->current() === null) {
            $this->activate($name);
        }

        $preserved = array_values(array_unique($preserved));

        return ['written' => $written, 'skipped' => $skipped, 'preserved' => $preserved];
    }

    /**
     * @return array{removed: int, preserved: list<string>}
     */
    public function remove(string $name, bool $force = false): array
    {
        $this->assertName($name);

        if (!in_array($name, $this->installed(), true)) {
            throw new SmileException(sprintf('Tema "%s" belum terpasang.', $name));
        }

        $metadata = $this->readMetadata($name);
        $hashes = is_array($metadata['files'] ?? null) ? $metadata['files'] : [];
        $publicHashes = is_array($metadata['public'] ?? null) ? $metadata['public'] : [];
        $directory = $this->root() . '/' . $name;
        $removed = 0;
        $preserved = [];

        foreach ($hashes as $relative => $hash) {
            if (!is_string($relative) || !is_string($hash)) {
                continue;
            }

            $target = $directory . '/' . $relative;

            if (!is_file($target)) {
                continue;
            }

            if (!$force && hash_file('sha256', $target) !== $hash) {
                $preserved[] = 'themes/' . $name . '/' . $relative;
                continue;
            }

            if (@unlink($target)) {
                $removed++;
            }
        }

        foreach ($publicHashes as $relative => $hash) {
            if (!is_string($relative) || !is_string($hash)) {
                continue;
            }

            $target = rtrim($this->basePath, '/') . '/public/themes/' . $name . '/' . $relative;

            if (!is_file($target)) {
                continue;
            }

            if (!$force && hash_file('sha256', $target) !== $hash) {
                $preserved[] = 'public/themes/' . $name . '/' . $relative;
                continue;
            }

            if (@unlink($target)) {
                $removed++;
            }
        }

        if ($preserved === []) {
            @unlink($directory . '/theme.json');

            if (@unlink($directory . '/custom.css')) {
                $removed++;
            }

            $this->removeEmptyDirectories($directory);
            $this->removeEmptyDirectories(rtrim($this->basePath, '/') . '/public/themes/' . $name);
        }

        if ($this->current() === $name) {
            @unlink($this->root() . '/.active');
        }

        return ['removed' => $removed, 'preserved' => array_values(array_unique($preserved))];
    }

    /**
     * Menulis override CSS tema tanpa menyentuh file tema inti.
     *
     * @param array{accent?: string, radius?: string, font?: string} $overrides
     */
    public function customize(string $name, array $overrides): string
    {
        $this->assertName($name);

        if (!in_array($name, $this->installed(), true)) {
            throw new SmileException(sprintf('Tema "%s" belum terpasang.', $name));
        }

        $variables = [];

        if (isset($overrides['accent']) && $overrides['accent'] !== '') {
            if (preg_match('/^#[0-9A-Fa-f]{3}([0-9A-Fa-f]{3})?$/', $overrides['accent']) !== 1) {
                throw new SmileException('--accent harus warna hex, mis. #7C5CFF.');
            }

            $variables['--sc-color-accent'] = $overrides['accent'];
        }

        if (isset($overrides['radius']) && $overrides['radius'] !== '') {
            if (preg_match('/^(0|[0-9]+(\.[0-9]+)?(px|rem|em))$/', $overrides['radius']) !== 1) {
                throw new SmileException('--radius harus panjang CSS, mis. 12px atau 0.75rem.');
            }

            $variables['--sc-radius-md'] = $overrides['radius'];
        }

        if (isset($overrides['font']) && $overrides['font'] !== '') {
            if (preg_match('/^[A-Za-z0-9 ,\'"\-\/]{1,120}$/', $overrides['font']) !== 1) {
                throw new SmileException('--font memuat karakter yang tidak diizinkan.');
            }

            $variables['--sc-font-sans'] = $overrides['font'];
        }

        $target = $this->root() . '/' . $name . '/custom.css';
        $css = '/* Kustomisasi tema ' . $name . " (dibuat `smile theme:customize`). */\n:root {\n";

        foreach ($variables as $property => $value) {
            $css .= '  ' . $property . ': ' . $value . ";\n";
        }

        $css .= "}\n";

        if ($variables === []) {
            if (is_file($target)) {
                return (string) @file_get_contents($target);
            }

            return '';
        }

        $this->writeFile($target, $css);

        return $css;
    }

    public function resetCustomization(string $name): bool
    {
        $this->assertName($name);
        $target = $this->root() . '/' . $name . '/custom.css';

        return is_file($target) && @unlink($target);
    }

    /**
     * @return array<string, mixed>
     */
    public function metadata(string $name): array
    {
        $this->assertName($name);

        if (!in_array($name, $this->installed(), true)) {
            throw new SmileException(sprintf('Tema "%s" belum terpasang.', $name));
        }

        return $this->readMetadata($name);
    }

    /**
     * @return list<string>
     */
    public function templates(string $name): array
    {
        $this->assertName($name);
        $directory = $this->root() . '/' . $name . '/templates';

        if (!is_dir($directory)) {
            return [];
        }

        $templates = [];

        foreach (scandir($directory) ?: [] as $entry) {
            if (str_ends_with($entry, '.php')) {
                $templates[] = $entry;
            }
        }

        sort($templates);

        return $templates;
    }

    /**
     * @return array<string, string> relative path => absolute source path
     */
    private function collectSourceFiles(string $source): array
    {
        $files = [];
        $isAurora = is_file($source . '/templates/layout.php') && is_file($source . '/dist/manifest.json');

        if ($isAurora) {
            $this->collectDirectory($source . '/templates', 'templates', $files);
            $this->collectDirectory($source . '/dist', 'assets', $files);
        } else {
            $this->collectDirectory($source, '', $files);
        }

        ksort($files);

        return $files;
    }

    /**
     * @param array<string, string> $files
     */
    private function collectDirectory(string $directory, string $prefix, array &$files, string $depth = ''): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || in_array($entry, ['.git', 'node_modules', 'vendor', 'src', 'demo', 'scripts'], true)) {
                continue;
            }

            $absolute = $directory . '/' . $entry;
            $relative = ($prefix === '' ? '' : $prefix . '/') . $entry;

            if (is_dir($absolute)) {
                $this->collectDirectory($absolute, $relative, $files, $depth . '/');
                continue;
            }

            if (!is_file($absolute) || in_array($entry, ['theme.json', 'package.json', 'package-lock.json'], true)) {
                continue;
            }

            $files[$relative] = $absolute;
        }
    }

    /**
     * @return array{version: string, description: string}
     */
    private function readSourceMetadata(string $source, string $name): array
    {
        $file = $source . '/theme.json';
        $version = '1.0.0';
        $description = 'Tema ' . $name;

        if (is_file($file)) {
            $decoded = json_decode((string) @file_get_contents($file), true);

            if (is_array($decoded)) {
                $version = is_string($decoded['version'] ?? null) ? $decoded['version'] : $version;
                $description = is_string($decoded['description'] ?? null) ? $decoded['description'] : $description;
            }
        } elseif (is_file($source . '/composer.json')) {
            $composer = json_decode((string) @file_get_contents($source . '/composer.json'), true);

            if (is_array($composer)) {
                $version = is_string($composer['version'] ?? null) ? $composer['version'] : $version;
                $description = is_string($composer['description'] ?? null) ? $composer['description'] : $description;
            }
        }

        return ['version' => $version, 'description' => $description];
    }

    /**
     * @return array<string, mixed>
     */
    private function readMetadata(string $name): array
    {
        $file = $this->root() . '/' . $name . '/theme.json';

        if (!is_file($file)) {
            return ['name' => $name, 'version' => '0.0.0', 'files' => [], 'public' => []];
        }

        $decoded = json_decode((string) @file_get_contents($file), true);

        return is_array($decoded) ? $decoded : ['name' => $name, 'version' => '0.0.0', 'files' => [], 'public' => []];
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function writeMetadata(string $name, array $metadata): void
    {
        $encoded = json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($encoded === false) {
            throw new SmileException('Metadata tema tidak dapat disandikan.');
        }

        $this->writeFile($this->root() . '/' . $name . '/theme.json', $encoded . "\n");
    }

    private function assertName(string $name): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,49}$/', $name) !== 1) {
            throw new SmileException('Nama tema harus huruf kecil, angka, titik, garis bawah, atau tanda hubung (maks 50 karakter).');
        }
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new SmileException(sprintf('Direktori "%s" tidak dapat dibuat.', $directory));
        }
    }

    private function writeFile(string $target, string $contents): void
    {
        $this->ensureDirectory(dirname($target));

        if (@file_put_contents($target, $contents, LOCK_EX) === false) {
            throw new SmileException(sprintf('File "%s" tidak dapat ditulis.', $target));
        }

        @chmod($target, 0640);
    }

    private function removeEmptyDirectories(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . '/' . $entry;

            if (is_dir($path)) {
                $this->removeEmptyDirectories($path);
            }
        }

        if ((scandir($directory) ?: []) === ['.', '..']) {
            @rmdir($directory);
        }
    }
}
