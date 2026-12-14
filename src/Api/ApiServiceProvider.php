<?php

declare(strict_types=1);

namespace SmileCore\Api;

use SmileCore\Api\Middleware\ApiVersion;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;
use SmileCore\Foundation\ServiceProvider;
use SmileCore\Routing\Router;

/**
 * Registers every API version under `/api/<version>` (blueprint §40).
 *
 * Route files declare paths without the prefix, so the same controller can serve v1 and a
 * future v2 under different files. Version middleware and `api.middleware` (throttling,
 * authentication) run before the controller.
 */
final class ApiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // No bindings: API responses are static helpers and route groups are registered in boot().
    }

    public function boot(): void
    {
        $router = $this->app->container()->get(Router::class);

        if (!$router instanceof Router) {
            throw new ConfigurationException('Binding Router tidak valid.');
        }

        $versions = $this->app->config('api.versions', []);

        if (!is_array($versions)) {
            throw new ConfigurationException('api.versions harus berupa array.');
        }

        foreach ($versions as $version => $options) {
            if (!is_string($version) || preg_match('/^v[0-9]+(?:\.[0-9]+)?$/', $version) !== 1) {
                throw new ConfigurationException('api.versions harus memakai nama versi seperti "v1".');
            }

            $options = is_array($options) ? $options : [];
            $files = $options['routes'] ?? [];

            if (!is_array($files)) {
                throw new ConfigurationException(sprintf('api.versions.%s.routes harus berisi daftar file route.', $version));
            }

            $sunset = isset($options['sunset']) && is_string($options['sunset']) ? $options['sunset'] : null;
            $middleware = array_merge(
                [new ApiVersion($version, ($options['deprecated'] ?? false) === true, $sunset)],
                $this->middleware($this->app->config('api.middleware', [])),
            );

            $router->group([
                'prefix' => 'api/' . $version,
                'as' => 'api.' . $version . '.',
                'middleware' => $middleware,
            ], function (Router $router) use ($files, $version): void {
                foreach ($files as $file) {
                    if (!is_string($file) || $file === '') {
                        throw new ConfigurationException(sprintf('api.versions.%s.routes harus berisi nama file.', $version));
                    }

                    $this->loadRoutes($router, $file);
                }
            });
        }
    }

    private function loadRoutes(Router $router, string $file): void
    {
        $path = $this->app->basePath($file);

        if (!is_file($path)) {
            return;
        }

        $registrar = (static function (string $routeFile): mixed {
            return require $routeFile;
        })($path);

        if (!is_callable($registrar)) {
            throw new SmileException(sprintf('File route API "%s" harus mengembalikan closure.', $file));
        }

        $registrar($router);
    }

    /**
     * @return list<\Psr\Http\Server\MiddlewareInterface|string>
     */
    private function middleware(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $middleware = [];

        foreach ($value as $entry) {
            if (is_string($entry) && $entry !== '') {
                $middleware[] = $entry;
            }
        }

        return $middleware;
    }
}
