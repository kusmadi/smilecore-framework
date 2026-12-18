<?php

declare(strict_types=1);

namespace SmileCore\Http;

use Psr\Container\ContainerInterface;
use Psr\Http\Server\MiddlewareInterface;
use SmileCore\Cache\ArrayStore;
use SmileCore\Cache\Cache;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\Handler;
use SmileCore\Exception\SmileException;
use SmileCore\Foundation\ServiceProvider;
use SmileCore\Http\Middleware\HandleCors;
use SmileCore\Http\Middleware\RequestId;
use SmileCore\Http\Middleware\RequestLog;
use SmileCore\Http\Middleware\RequestSizeLimit;
use SmileCore\Http\Middleware\SecurityHeaders;
use SmileCore\Http\Middleware\StartSession;
use SmileCore\Http\Middleware\ThrottleRequests;
use SmileCore\Http\Middleware\TrustProxies;
use SmileCore\Http\Middleware\VerifyCsrfToken;
use SmileCore\Routing\Router;
use SmileCore\Routing\UrlGenerator;
use SmileCore\Security\Csrf;
use SmileCore\Security\RateLimiter;
use SmileCore\Session\ArraySessionStorage;
use SmileCore\Session\FileSessionStorage;
use SmileCore\Session\SessionManager;
use SmileCore\Session\SessionStorage;
use SmileCore\View\Engine;

/**
 * Binds the HTTP stack and loads route files. Registered by the application skeleton; apps
 * that only use the CLI can skip it.
 */
final class HttpServiceProvider extends ServiceProvider
{
    /**
     * @var list<class-string<MiddlewareInterface>>
     */
    public const DEFAULT_MIDDLEWARE = [
        TrustProxies::class,
        RequestId::class,
        SecurityHeaders::class,
        RequestSizeLimit::class,
        HandleCors::class,
        StartSession::class,
        VerifyCsrfToken::class,
    ];

    public function register(): void
    {
        $container = $this->app->container();

        $container->singleton(Router::class, static fn (): Router => new Router());
        $container->singleton(
            UrlGenerator::class,
            static fn (ContainerInterface $c): UrlGenerator => new UrlGenerator($c->get(Router::class)),
        );
        $container->singleton(
            Engine::class,
            fn (): Engine => new Engine(
                $this->app->paths()->resources('views'),
                $this->app->container()->get(UrlGenerator::class),
            ),
        );
        $container->singleton(SessionStorage::class, fn (): SessionStorage => $this->sessionStorage());
        $container->singleton(
            SessionManager::class,
            fn (ContainerInterface $c): SessionManager => new SessionManager(
                $c->get(SessionStorage::class),
                (array) $this->app->config('session', []),
            ),
        );
        $container->singleton(Csrf::class, static fn (): Csrf => new Csrf());

        $container->bind(
            StartSession::class,
            static fn (ContainerInterface $c): StartSession => new StartSession($c->get(SessionManager::class)),
        );
        $container->bind(
            VerifyCsrfToken::class,
            fn (ContainerInterface $c): VerifyCsrfToken => new VerifyCsrfToken(
                $c->get(Csrf::class),
                $this->stringList($this->app->config('security.csrf_except', [])),
            ),
        );
        $container->bind(
            SecurityHeaders::class,
            fn (): SecurityHeaders => new SecurityHeaders(
                (array) $this->app->config('security.headers', []),
                (array) $this->app->config('security.csp', []),
                (array) $this->app->config('security.hsts', []),
            ),
        );
        $container->bind(
            TrustProxies::class,
            fn (): TrustProxies => new TrustProxies($this->stringList($this->app->config('http.trusted_proxies', []))),
        );
        $container->bind(RequestId::class, static fn (): RequestId => new RequestId());
        $container->bind(
            RequestLog::class,
            fn (): RequestLog => new RequestLog($this->app->paths()->logs() . '/request.log'),
        );
        $container->bind(
            RequestSizeLimit::class,
            fn (): RequestSizeLimit => new RequestSizeLimit($this->nonNegative('security.max_body_bytes', 10_485_760)),
        );
        $container->bind(
            HandleCors::class,
            fn (): HandleCors => new HandleCors((array) $this->app->config('security.cors', [])),
        );
        $container->singleton(
            RateLimiter::class,
            static function (ContainerInterface $c): RateLimiter {
                // `has(Cache::class)` hanya berarti kelasnya ada, bukan bahwa binding-nya
                // terpasang: tanpa CacheServiceProvider, `get()` mencoba autowire dan gagal
                // karena constructor Cache butuh Store. Throttle tetap harus jalan.
                try {
                    $cache = $c->get(Cache::class);
                } catch (\Throwable) {
                    $cache = new Cache(new ArrayStore());
                }

                return new RateLimiter($cache);
            },
        );
        $throttle = static fn (ContainerInterface $c): ThrottleRequests => new ThrottleRequests($c->get(RateLimiter::class));
        $container->bind(ThrottleRequests::class, $throttle);
        // Route shorthand from blueprint §30: ->middleware('throttle:60,1').
        $container->bind('throttle', $throttle);

        $container->singleton(
            ArgumentResolver::class,
            static fn (ContainerInterface $c): ArgumentResolver => new ArgumentResolver($c),
        );
        $container->singleton(
            ExceptionRenderer::class,
            fn (): ExceptionRenderer => new ExceptionRenderer(
                $this->app->debug(),
                new Handler($this->app->debug(), $this->app->paths()->logs() . '/app.log'),
            ),
        );
        $container->singleton(
            Kernel::class,
            fn (ContainerInterface $c): Kernel => new Kernel(
                $c,
                $c->get(Router::class),
                $c->get(ArgumentResolver::class),
                $c->get(ExceptionRenderer::class),
                $this->middlewareList($this->app->config('http.middleware', self::DEFAULT_MIDDLEWARE)),
            ),
        );
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, static fn (mixed $entry): bool => is_string($entry)));
    }

    /**
     * @return list<MiddlewareInterface|string>
     */
    private function middlewareList(mixed $value): array
    {
        return $this->stringList($value);
    }

    private function nonNegative(string $key, int $default): int
    {
        $value = $this->app->config($key, $default);

        return is_numeric($value) ? max(0, (int) $value) : $default;
    }

    public function boot(): void
    {
        $router = $this->app->container()->get(Router::class);
        $cached = $this->app->paths()->cache('routes.php');

        if (is_file($cached)) {
            $routes = (static function (string $file): mixed {
                return require $file;
            })($cached);

            if (!is_array($routes)) {
                throw new ConfigurationException(sprintf(
                    'Route cache "%s" harus mengembalikan array. Jalankan: php smile route:clear',
                    $cached,
                ));
            }

            $router->import($routes);

            return;
        }

        foreach ((array) $this->app->config('http.routes', ['routes/web.php']) as $file) {
            if (!is_string($file)) {
                throw new ConfigurationException('http.routes harus berisi daftar nama file.');
            }

            $path = $this->app->basePath($file);

            if (!is_file($path)) {
                continue;
            }

            $registrar = (static function (string $routeFile): mixed {
                return require $routeFile;
            })($path);

            if (!is_callable($registrar)) {
                throw new SmileException(sprintf('File route "%s" harus mengembalikan closure.', $file));
            }

            $registrar($router);
        }
    }

    private function sessionStorage(): SessionStorage
    {
        $driver = $this->app->config('session.driver', 'file');

        return match ($driver) {
            'file' => new FileSessionStorage($this->app->paths()->storage('framework/sessions')),
            'array' => new ArraySessionStorage(),
            default => throw new ConfigurationException(sprintf(
                'session.driver "%s" tidak dikenal. Gunakan "file" atau "array".',
                is_scalar($driver) ? (string) $driver : get_debug_type($driver),
            )),
        };
    }

}
