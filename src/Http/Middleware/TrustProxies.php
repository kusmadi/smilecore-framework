<?php

declare(strict_types=1);

namespace SmileCore\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SmileCore\Http\ClientIp;

/**
 * Reads `X-Forwarded-Proto` and `X-Forwarded-For` from configured reverse proxies.
 *
 * A TLS-terminating proxy (Nginx, a load balancer, Cloudflare) reaches PHP over plain HTTP,
 * so the request scheme is `http` even when the visitor used HTTPS. That would turn off the
 * `Secure` cookie flag and HSTS. This middleware upgrades the scheme and records the real
 * visitor address only when the direct peer (`REMOTE_ADDR`) is in the trusted list; anyone
 * else can send the headers without effect.
 *
 * The visitor address from `X-Forwarded-For` is stored in the `ClientIp::ATTRIBUTE`
 * attribute. Read it with `ClientIp::from($request)`; rate limits and login attempts use
 * that helper.
 *
 * Put it first in the global middleware stack, before `SecurityHeaders` and `StartSession`.
 * Entries are exact IP addresses or CIDR ranges, IPv4 or IPv6. A wildcard is not supported.
 */
final class TrustProxies implements MiddlewareInterface
{
    /**
     * @var list<string>
     */
    private array $trustedProxies = [];

    /**
     * @param array<int|string, mixed> $trustedProxies
     */
    public function __construct(array $trustedProxies = [])
    {
        foreach ($trustedProxies as $proxy) {
            if (is_string($proxy) && trim($proxy) !== '') {
                $this->trustedProxies[] = trim($proxy);
            }
        }
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$this->isTrusted($this->remoteAddress($request))) {
            return $handler->handle($request);
        }

        $client = $this->forwardedClient($request);

        if ($client !== null) {
            $request = $request->withAttribute(ClientIp::ATTRIBUTE, $client);
        }

        $proto = strtolower(trim(explode(',', $request->getHeaderLine('X-Forwarded-Proto'))[0]));

        if ($proto === 'https' && $request->getUri()->getScheme() !== 'https') {
            $request = $request->withUri($request->getUri()->withScheme('https'));
        }

        return $handler->handle($request);
    }

    private function remoteAddress(ServerRequestInterface $request): string
    {
        $server = $request->getServerParams();
        $address = $server['REMOTE_ADDR'] ?? '';

        return is_string($address) ? trim($address) : '';
    }

    /**
     * Walks `X-Forwarded-For` from right to left and returns the first address that is not
     * a trusted proxy, so a client cannot choose its own address by sending the header.
     * If every entry is trusted, the leftmost entry is the original client.
     */
    private function forwardedClient(ServerRequestInterface $request): ?string
    {
        $header = trim($request->getHeaderLine('X-Forwarded-For'));

        if ($header === '') {
            return null;
        }

        $addresses = [];

        foreach (explode(',', $header) as $part) {
            $address = trim($part);

            if (filter_var($address, FILTER_VALIDATE_IP) === false) {
                return null;
            }

            $addresses[] = $address;
        }

        for ($index = count($addresses) - 1; $index >= 0; $index--) {
            if (!$this->isTrusted($addresses[$index])) {
                return $addresses[$index];
            }
        }

        return $addresses[0];
    }

    private function isTrusted(string $address): bool
    {
        if ($address === '') {
            return false;
        }

        foreach ($this->trustedProxies as $proxy) {
            if ($this->matches($address, $proxy)) {
                return true;
            }
        }

        return false;
    }

    private function matches(string $address, string $rule): bool
    {
        if (!str_contains($rule, '/')) {
            return hash_equals($rule, $address);
        }

        [$subnet, $bits] = explode('/', $rule, 2);

        if (preg_match('/^\d{1,3}$/', $bits) !== 1) {
            return false;
        }

        $addressBinary = @inet_pton($address);
        $subnetBinary = @inet_pton($subnet);

        if ($addressBinary === false || $subnetBinary === false || strlen($addressBinary) !== strlen($subnetBinary)) {
            return false;
        }

        $bits = (int) $bits;
        $maxBits = strlen($addressBinary) * 8;

        if ($bits < 0 || $bits > $maxBits) {
            return false;
        }

        $wholeBytes = intdiv($bits, 8);

        if (substr($addressBinary, 0, $wholeBytes) !== substr($subnetBinary, 0, $wholeBytes)) {
            return false;
        }

        $remainingBits = $bits % 8;

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($addressBinary[$wholeBytes]) & $mask) === (ord($subnetBinary[$wholeBytes]) & $mask);
    }
}
