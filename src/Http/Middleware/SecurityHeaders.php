<?php

declare(strict_types=1);

namespace SmileCore\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Adds the baseline security headers from blueprint §30 no. 10.
 *
 * Every response gets a per-request CSP nonce, exposed as the `csp_nonce` request attribute
 * and through the `csp_nonce()` helper for views. Inline scripts must carry that nonce;
 * `'unsafe-inline'` is only used for styles, where the trade-off is documented in
 * docs/security.md. HSTS is sent only over HTTPS, never during local development.
 */
final class SecurityHeaders implements MiddlewareInterface
{
    public const NONCE_ATTRIBUTE = 'csp_nonce';

    /**
     * @var array<string, string>
     */
    private const BASE_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        'Cross-Origin-Opener-Policy' => 'same-origin',
    ];

    /**
     * @param array<string, string> $overrides
     * @param array<string, mixed>  $csp    config `security.csp`
     * @param array<string, mixed>  $hsts   config `security.hsts`
     */
    public function __construct(
        private readonly array $overrides = [],
        private readonly array $csp = [],
        private readonly array $hsts = [],
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $nonce = self::nonce();

        $GLOBALS['__smile_csp_nonce'] = $nonce;

        $response = $handler->handle($request->withAttribute(self::NONCE_ATTRIBUTE, $nonce));

        foreach ($this->headers($request, $nonce) as $name => $value) {
            if (!$response->hasHeader($name)) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response;
    }

    /**
     * @return array<string, string>
     */
    private function headers(ServerRequestInterface $request, string $nonce): array
    {
        $headers = array_merge(self::BASE_HEADERS, $this->overrides);
        $csp = $this->contentSecurityPolicy($nonce);

        if ($csp !== null) {
            $name = $this->flag('csp', 'report_only', false)
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';

            $headers[$name] = $csp;
        }

        if ($this->hstsEnabled() && $request->getUri()->getScheme() === 'https') {
            $maxAge = $this->int('hsts', 'max_age', 31_536_000);
            $value = sprintf('max-age=%d', max(0, $maxAge));

            if ($this->flag('hsts', 'include_subdomains', true)) {
                $value .= '; includeSubDomains';
            }

            if ($this->flag('hsts', 'preload', false)) {
                $value .= '; preload';
            }

            $headers['Strict-Transport-Security'] = $value;
        }

        return $headers;
    }

    private function contentSecurityPolicy(string $nonce): ?string
    {
        if (!$this->flag('csp', 'enabled', true)) {
            return null;
        }

        $directives = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'none'"],
            'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'"],
            'connect-src' => ["'self'"],
            'form-action' => ["'self'"],
            'script-src' => array_merge(
                ["'self'"],
                ["'nonce-" . $nonce . "'"],
                $this->list('csp', 'script_src'),
            ),
            'style-src' => array_merge(
                ["'self'"],
                ["'unsafe-inline'"],
                $this->list('csp', 'style_src'),
            ),
        ];

        /** @var array<string, mixed> $extra */
        $extra = is_array($this->csp['directives'] ?? null) ? $this->csp['directives'] : [];

        foreach ($extra as $directive => $values) {
            if (!is_string($directive) || preg_match('/^[a-z\-]+$/', $directive) !== 1) {
                continue;
            }

            $directives[$directive] = is_array($values)
                ? array_values(array_filter($values, static fn (mixed $v): bool => is_string($v) && $v !== ''))
                : [];
        }

        $parts = [];

        foreach ($directives as $directive => $values) {
            if ($values === []) {
                continue;
            }

            $parts[] = $directive . ' ' . implode(' ', $values);
        }

        return implode('; ', $parts);
    }

    /**
     * @return list<string>
     */
    private function list(string $section, string $key): array
    {
        $config = $section === 'csp' ? $this->csp : $this->hsts;
        $value = $config[$key] ?? [];

        if (!is_array($value)) {
            return [];
        }

        $list = [];

        foreach ($value as $entry) {
            if (is_string($entry) && $entry !== '') {
                $list[] = $entry;
            }
        }

        return $list;
    }

    private function flag(string $section, string $key, bool $default): bool
    {
        $config = $section === 'csp' ? $this->csp : $this->hsts;
        $value = $config[$key] ?? $default;

        return is_bool($value) ? $value : $default;
    }

    private function hstsEnabled(): bool
    {
        return $this->flag('hsts', 'enabled', true);
    }

    private function int(string $section, string $key, int $default): int
    {
        $config = $section === 'hsts' ? $this->hsts : $this->csp;
        $value = $config[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }

    private static function nonce(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
    }
}
