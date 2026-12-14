<?php

declare(strict_types=1);

namespace SmileCore\View;

use SmileCore\View\Exception\ViewException;
use Stringable;
use Throwable;

/**
 * The `$this` available inside every view file.
 *
 * Escaping is explicit (`$this->e()`), but every helper that builds markup — `attr()`,
 * `component()`, `raw()` — either escapes its inputs or is documented as trusted output.
 */
final class View
{
    private ?string $layout = null;

    /**
     * @var array<string, string>
     */
    private array $sections = [];

    /**
     * @var list<string>
     */
    private array $sectionStack = [];

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        private readonly Engine $engine,
        private readonly array $data = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $view, array $data = []): string
    {
        $content = $this->capture($this->engine->resolve($view), $data);

        if ($this->layout === null) {
            return $content;
        }

        $layout = $this->layout;
        $this->layout = null;

        return $this->capture($this->engine->resolve($layout), ['content' => $content] + $data);
    }

    public function layout(string $view): void
    {
        $this->layout = $view;
    }

    public function start(string $name): void
    {
        $this->sectionStack[] = $name;
        ob_start();
    }

    public function stop(): void
    {
        $name = array_pop($this->sectionStack);

        if ($name === null) {
            throw new ViewException('stop() dipanggil tanpa start().');
        }

        $output = ob_get_clean();
        $this->sections[$name] = is_string($output) ? $output : '';
    }

    public function section(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    public function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '';
        }

        if (!is_scalar($value) && !$value instanceof Stringable) {
            throw ViewException::unsupportedValue('e', get_debug_type($value));
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Output without escaping. Only for trusted markup: rendered content, CSRF fields,
     * components, and allowlisted HTML produced by the application itself.
     */
    public function raw(string $value): string
    {
        return $value;
    }

    /**
     * @param array<string, scalar|bool|null> $attributes
     */
    public function attr(array $attributes): string
    {
        $parts = [];

        foreach ($attributes as $name => $value) {
            if ($value === null || $value === false || $value === '') {
                continue;
            }

            if (preg_match('/^[A-Za-z_:][A-Za-z0-9_:\.-]*$/', $name) !== 1) {
                throw new ViewException(sprintf('Nama atribut HTML tidak valid: "%s".', $name));
            }

            $parts[] = $value === true
                ? $name
                : sprintf('%s="%s"', $name, $this->e($value));
        }

        return implode(' ', $parts);
    }

    /**
     * @param array<string, scalar> $parameters
     */
    public function route(string $name, array $parameters = []): string
    {
        $urls = $this->engine->urls();

        if ($urls === null) {
            throw new ViewException('UrlGenerator tidak tersedia untuk helper route().');
        }

        return $urls->to($name, $parameters);
    }

    public function asset(string $path): string
    {
        return '/assets/' . ltrim($path, '/');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function component(string $view, array $data = []): string
    {
        return $this->capture($this->engine->resolve($view), $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function capture(string $file, array $data): string
    {
        $renderer = function (string $__file, array $__data): void {
            extract($__data, EXTR_SKIP);

            require $__file;
        };

        $level = ob_get_level();
        ob_start();

        try {
            $renderer($file, $data + $this->data);
        } catch (Throwable $exception) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw $exception;
        }

        $output = ob_get_clean();

        return is_string($output) ? $output : '';
    }
}
