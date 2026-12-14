<?php

declare(strict_types=1);

namespace SmileCore\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The address that should be treated as the visitor's address.
 *
 * `TrustProxies` stores the address from `X-Forwarded-For` in the `client_ip` attribute
 * when the direct peer is a configured proxy. Everything else (rate limits, login attempts,
 * logs, audit code) must call this class instead of reading `REMOTE_ADDR` directly, so it
 * sees the same address.
 */
final class ClientIp
{
    public const ATTRIBUTE = 'client_ip';

    public static function from(ServerRequestInterface $request): string
    {
        $resolved = $request->getAttribute(self::ATTRIBUTE);

        if (is_string($resolved) && $resolved !== '') {
            return $resolved;
        }

        $address = $request->getServerParams()['REMOTE_ADDR'] ?? '';

        if (is_string($address) && trim($address) !== '') {
            return trim($address);
        }

        return 'unknown';
    }
}
