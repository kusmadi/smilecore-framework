<?php

declare(strict_types=1);

namespace SmileCore\View;

use SmileCore\Routing\UrlGenerator;
use SmileCore\View\Exception\ViewException;

/**
 * Resolves and renders PHP-native views (ADR-0005).
 *
 * Dot notation maps to directories: `guestbook.index` → `guestbook/index.php`. Names are
 * validated and traversal segments rejected, so a view name can never escape the view root.
 */
final class Engine
{
    public function __construct(
        private readonly string $path,
        private readonly ?UrlGenerator $urls = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $view, array $data = []): string
    {
        return (new View($this, $data))->render($view);
    }

    public function exists(string $view): bool
    {
        try {
            $this->resolve($view);
        } catch (ViewException) {
            return false;
        }

        return true;
    }

    public function resolve(string $view): string
    {
        if ($view === '' || preg_match('/^[A-Za-z0-9_.\-\/]+$/', $view) !== 1) {
            throw ViewException::invalidName($view);
        }

        // Checked before dot-to-slash conversion, otherwise `..` would be rewritten first.
        if (str_contains($view, '..')) {
            throw ViewException::invalidName($view);
        }

        $relative = str_replace('.', '/', $view);

        $file = rtrim($this->path, '/') . '/' . $relative . '.php';

        if (!is_file($file)) {
            throw ViewException::notFound($view, $file);
        }

        return $file;
    }

    public function urls(): ?UrlGenerator
    {
        return $this->urls;
    }
}
