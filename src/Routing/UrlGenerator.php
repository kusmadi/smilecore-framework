<?php

declare(strict_types=1);

namespace SmileCore\Routing;

use SmileCore\Exception\SmileException;

/**
 * Builds URLs from route names, substituting and encoding path parameters.
 */
final class UrlGenerator
{
    public function __construct(private readonly Router $router)
    {
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function to(string $name, array $parameters = []): string
    {
        $route = $this->router->routeByName($name);

        return (string) preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)(?::[^}]+)?\}/',
            static function (array $matches) use ($parameters, $name): string {
                $parameter = $matches[1];

                if (!array_key_exists($parameter, $parameters)) {
                    throw new SmileException(sprintf(
                        'Parameter "%s" wajib diisi untuk route "%s".',
                        $parameter,
                        $name,
                    ));
                }

                $value = $parameters[$parameter];

                if (!is_scalar($value)) {
                    throw new SmileException(sprintf('Parameter "%s" harus berupa skalar.', $parameter));
                }

                return rawurlencode((string) $value);
            },
            $route->path,
        );
    }
}
