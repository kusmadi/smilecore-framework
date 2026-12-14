<?php

declare(strict_types=1);

namespace SmileCore\Foundation;

use Psr\Container\ContainerInterface;
use SmileCore\Config\Config;
use SmileCore\Config\Loader;
use SmileCore\Container\Container;
use SmileCore\Env\Env;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;

/**
 * The application kernel: owns paths, environment, configuration, the container, and providers.
 *
 * Boot is idempotent and fails closed: invalid configuration stops the process with a
 * ConfigurationException instead of continuing with defaults that hide mistakes.
 */
final class Application
{
    public const ENVIRONMENTS = ['local', 'testing', 'staging', 'production'];

    public const MINIMUM_PHP = '8.4.1';

    private readonly Container $container;

    private readonly Paths $paths;

    private Config $config;

    private bool $booted = false;

    /**
     * @var list<ServiceProvider>
     */
    private array $providers = [];

    public function __construct(
        string $basePath,
        ?Container $container = null,
        private readonly Env $env = new Env(),
    ) {
        $this->paths = Paths::fromBasePath($basePath);
        $this->container = $container ?? new Container();
        $this->config = new Config();
    }

    public static function create(string $basePath): self
    {
        return new self($basePath);
    }

    /**
     * Register a provider. Must be called before boot(); after boot the provider list is frozen,
     * because late registration silently produces half-configured applications.
     */
    public function register(ServiceProvider $provider): self
    {
        if ($this->booted) {
            throw new SmileException('ServiceProvider tidak dapat didaftarkan setelah aplikasi di-boot.');
        }

        $this->providers[] = $provider;

        return $this;
    }

    public function boot(): self
    {
        if ($this->booted) {
            return $this;
        }

        Env::load($this->paths->base('.env'));

        $this->config = new Config($this->loadConfig());

        $this->validateConfiguration();

        $this->registerCoreBindings();

        foreach ($this->providers as $provider) {
            $provider->register();
        }

        foreach ($this->providers as $provider) {
            $provider->boot();
        }

        $this->booted = true;

        return $this;
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function paths(): Paths
    {
        return $this->paths;
    }

    public function env(): Env
    {
        return $this->env;
    }

    public function config(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? $this->config->all() : $this->config->get($key, $default);
    }

    public function environment(): string
    {
        return $this->config->string('app.env', 'production');
    }

    public function isProduction(): bool
    {
        return $this->environment() === 'production';
    }

    /**
     * Debug is never enabled in production, even if APP_DEBUG is set in the environment.
     */
    public function debug(): bool
    {
        return !$this->isProduction() && $this->config->bool('app.debug', false);
    }

    public function version(): string
    {
        return Version::current();
    }

    public function booted(): bool
    {
        return $this->booted;
    }

    public function basePath(string ...$segments): string
    {
        return $this->paths->base(...$segments);
    }

    /**
     * Prefer `smile config:cache` output; fall back to reading config/*.php.
     *
     * A cached file is only trusted when it returns an array. Environment variables are
     * still loaded first, so `env()` outside config files keeps working.
     *
     * @return array<string, mixed>
     */
    private function loadConfig(): array
    {
        $cached = $this->paths->cache('config.php');

        if (is_file($cached)) {
            $values = (static function (string $file): mixed {
                return require $file;
            })($cached);

            if (!is_array($values)) {
                throw new ConfigurationException(sprintf(
                    'Config cache "%s" harus mengembalikan array. Jalankan: php smile config:clear',
                    $cached,
                ));
            }

            /** @var array<string, mixed> $values */
            return $values;
        }

        return (new Loader())->load($this->paths->config());
    }

    private function registerCoreBindings(): void
    {
        $this->container->instance(self::class, $this);
        $this->container->instance(Container::class, $this->container);
        $this->container->instance(ContainerInterface::class, $this->container);
        $this->container->instance(Config::class, $this->config);
        $this->container->instance(Env::class, $this->env);
        $this->container->instance(Paths::class, $this->paths);
    }

    private function validateConfiguration(): void
    {
        $problems = [];

        if ($this->config->string('app.name') === '') {
            $problems[] = 'config/app.php: "name" wajib diisi (atau set APP_NAME di .env).';
        }

        $environment = $this->config->string('app.env', 'production');

        if (!in_array($environment, self::ENVIRONMENTS, true)) {
            $problems[] = sprintf(
                'config/app.php: "env" harus salah satu dari %s, mendapat "%s".',
                implode('/', self::ENVIRONMENTS),
                $environment,
            );
        }

        $key = $this->config->string('app.key');

        if ($environment === 'production' && $key === '') {
            $problems[] = 'APP_KEY wajib diisi saat APP_ENV=production (set APP_KEY minimal 32 karakter di .env).';
        }

        // A key shorter than 32 characters is unsafe for encryption but does not block boot in
        // local/testing; `smile doctor` reports it as WARN (blueprint §5.2, §13.3).

        if (version_compare(PHP_VERSION, self::MINIMUM_PHP, '<')) {
            $problems[] = sprintf('SmileCore membutuhkan PHP >= %s, terpasang %s.', self::MINIMUM_PHP, PHP_VERSION);
        }

        if ($problems !== []) {
            throw ConfigurationException::withProblems($problems);
        }
    }

}
