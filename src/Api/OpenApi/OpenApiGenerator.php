<?php

declare(strict_types=1);

namespace SmileCore\Api\OpenApi;

use SmileCore\Exception\ConfigurationException;
use SmileCore\Routing\Route;
use SmileCore\Routing\Router;

/**
 * Builds an OpenAPI 3.1 document from the routes actually registered for one API version.
 *
 * Paths, methods, path parameters, and operation ids come from the router, so the document
 * cannot drift from the code. `api.openapi.operations` may override or enrich one operation;
 * `api.openapi.schemas` adds component schemas (for example the resources a bake command
 * generated) and `api.openapi.security_schemes` adds security schemes such as `bearerAuth`.
 *
 * @internal
 */
final class OpenApiGenerator
{
    /**
     * @var array<string, mixed>
     */
    private readonly array $openapi;

    /**
     * @param array<string, mixed> $config the whole `api` config block
     */
    public function __construct(
        private readonly array $config,
        private readonly string $version,
    ) {
        $openapi = $config['openapi'] ?? [];

        if (!is_array($openapi)) {
            throw new ConfigurationException('api.openapi harus berupa array.');
        }

        $this->openapi = $openapi;
    }

    /**
     * @return array<string, mixed>
     */
    public function generate(Router $router): array
    {
        $prefix = '/api/' . $this->version;
        $paths = [];

        foreach ($router->routes() as $route) {
            $path = $route->path;

            if ($path !== $prefix . '/' && !str_starts_with($path, $prefix . '/')) {
                continue;
            }

            $method = strtolower($route->method);

            if (!in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                continue;
            }

            $paths[$path][$method] = $this->operation($route, $path, $method);
        }

        ksort($paths);

        foreach ($paths as &$operations) {
            ksort($operations);
        }

        unset($operations);

        $info = [
            'title' => $this->string('title', 'SmileCore API'),
            'version' => $this->string('version', '1.0.0'),
        ];

        if (isset($this->openapi['description']) && is_string($this->openapi['description'])) {
            $info['description'] = $this->openapi['description'];
        }

        $components = ['schemas' => $this->schemas()];
        $securitySchemes = $this->openapi['security_schemes'] ?? null;

        if (is_array($securitySchemes) && $securitySchemes !== []) {
            $components['securitySchemes'] = $securitySchemes;
        }

        $spec = [
            'openapi' => '3.1.0',
            'info' => $info,
            'paths' => $paths === [] ? new \stdClass() : $paths,
            'components' => $components,
        ];

        $servers = $this->openapi['servers'] ?? null;

        if (is_array($servers) && $servers !== []) {
            $spec['servers'] = array_values($servers);
        }

        $security = $this->openapi['security'] ?? null;

        if (is_array($security) && $security !== []) {
            $spec['security'] = array_values($security);
        }

        $tags = [];

        foreach (array_keys($paths) as $path) {
            $tags[$this->tag((string) $path)] = true;
        }

        $tags = array_keys($tags);
        sort($tags);

        if ($tags !== []) {
            $spec['tags'] = array_map(static fn (string $tag): array => ['name' => $tag], $tags);
        }

        return $spec;
    }

    /**
     * @param array<string, mixed> $spec
     */
    public function toJson(array $spec): string
    {
        return json_encode(
            $spec,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ) . "\n";
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(Route $route, string $path, string $method): array
    {
        $pathParameters = $this->pathParameters($route, $path);
        $parameters = $pathParameters === [] && $method === 'get'
            ? $this->queryParameters()
            : $pathParameters;

        $operation = [
            'summary' => sprintf('%s %s', strtoupper($method), $path),
            'operationId' => $this->operationId($route, $method, $path),
            'tags' => [$this->tag($path)],
            'parameters' => $parameters,
            'responses' => $this->responses($method, $pathParameters !== []),
        ];

        foreach ([strtoupper($method) . ' ' . $path, $method . ' ' . $path] as $key) {
            $override = $this->openapi['operations'][$key] ?? null;

            if (is_array($override)) {
                /** @var array<string, mixed> $operation */
                $operation = array_replace_recursive($operation, $override);

                break;
            }
        }

        return $operation;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pathParameters(Route $route, string $path): array
    {
        $parameters = [];
        $wheres = $route->wheres();

        if (preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $path, $matches) === false) {
            return [];
        }

        foreach ($matches[1] as $name) {
            $parameters[] = [
                'name' => $name,
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => ($wheres[$name] ?? '') === '\\d+' ? 'integer' : 'string'],
            ];
        }

        return $parameters;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function queryParameters(): array
    {
        return [
            ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]],
            ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]],
            ['name' => 'sort', 'in' => 'query', 'schema' => ['type' => 'string'], 'example' => '-created_at,name'],
            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => 100]],
            [
                'name' => 'filter',
                'in' => 'query',
                'style' => 'deepObject',
                'explode' => true,
                'schema' => ['type' => 'object', 'additionalProperties' => true],
            ],
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function responses(string $method, bool $hasPathParameter): array
    {
        $errorRef = ['$ref' => '#/components/schemas/Error'];
        $jsonError = ['content' => ['application/json' => ['schema' => $errorRef]]];
        $responses = [];

        if ($method === 'post') {
            $responses['201'] = ['description' => 'Resource dibuat'];
            $responses['422'] = ['description' => 'Validasi gagal'] + $jsonError;
        } elseif ($method === 'delete') {
            $responses['204'] = ['description' => 'Resource dihapus'];
        } else {
            $responses['200'] = [
                'description' => 'Berhasil',
                'content' => ['application/json' => ['schema' => ['type' => 'object']]],
            ];
        }

        $responses['400'] = ['description' => 'Request tidak valid'] + $jsonError;

        if ($hasPathParameter) {
            $responses['404'] = ['description' => 'Resource tidak ditemukan'] + $jsonError;
        }

        if ($this->hasSecurity()) {
            $responses['401'] = ['description' => 'Belum terautentikasi'] + $jsonError;
            $responses['403'] = ['description' => 'Tidak berhak'] + $jsonError;
        }

        if ($this->hasThrottle()) {
            $responses['429'] = ['description' => 'Terlalu banyak permintaan'] + $jsonError;
        }

        ksort($responses, SORT_STRING);

        return $responses;
    }

    /**
     * @return array<string, mixed>
     */
    private function schemas(): array
    {
        $schemas = [
            'Error' => [
                'type' => 'object',
                'required' => ['error'],
                'properties' => [
                    'error' => [
                        'type' => 'object',
                        'required' => ['code', 'message'],
                        'properties' => [
                            'code' => ['type' => 'string'],
                            'message' => ['type' => 'string'],
                            'details' => ['type' => 'object', 'additionalProperties' => true],
                            'request_id' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
        ];

        $custom = $this->openapi['schemas'] ?? null;

        if (is_array($custom)) {
            $schemas = array_replace($schemas, $custom);
        }

        return $schemas;
    }

    private function operationId(Route $route, string $method, string $path): string
    {
        $name = $route->getName();

        if ($name !== null) {
            $prefix = 'api.' . $this->version . '.';

            if (str_starts_with($name, $prefix)) {
                $name = substr($name, strlen($prefix));
            }
        }

        $name ??= $method . '_' . trim($path, '/');
        $identifier = preg_replace('/[^A-Za-z0-9_]+/', '_', $name);
        $identifier = $identifier === null ? '' : trim($identifier, '_');

        return $identifier === '' ? $method : $identifier;
    }

    private function tag(string $path): string
    {
        $segments = array_values(array_filter(explode('/', trim($path, '/'))));
        $tag = $segments[2] ?? '';

        return $tag === '' ? 'default' : $tag;
    }

    private function hasSecurity(): bool
    {
        $security = $this->openapi['security'] ?? null;

        return is_array($security) && $security !== [];
    }

    private function hasThrottle(): bool
    {
        $middleware = $this->config['middleware'] ?? [];

        return is_array($middleware) && in_array('throttle', $middleware, true);
    }

    private function string(string $key, string $default): string
    {
        $value = $this->openapi[$key] ?? $default;

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
