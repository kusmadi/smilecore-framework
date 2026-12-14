<?php

declare(strict_types=1);

namespace SmileCore\Session;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use SmileCore\Http\Cookie;
use Throwable;

/**
 * Starts sessions from the request cookie and commits them to the response cookie.
 *
 * Cookie defaults follow blueprint §9.1: HttpOnly, SameSite=Lax, Secure whenever the request
 * is HTTPS (or forced by config).
 */
final class SessionManager
{
    public const DEFAULT_COOKIE = 'smile_session';

    private bool $secure = false;

    /**
     * $gcEvery controls expired-file housekeeping for the file driver: 1 sweeps on every
     * request (deterministic, used by tests), 0 disables it, and N > 1 sweeps roughly one
     * request in N.
     *
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly SessionStorage $storage,
        private readonly array $config = [],
        private readonly int $gcEvery = 100,
    ) {
    }

    public function start(ServerRequestInterface $request): Session
    {
        $this->secure = $this->resolveSecure($request);
        $this->collectGarbage();

        $cookieName = $this->cookieName();
        $cookies = $request->getCookieParams();
        $id = $cookies[$cookieName] ?? null;

        if (is_string($id) && preg_match('/^[a-f0-9]{40}$/', $id) === 1) {
            $data = $this->storage->read($id);

            if ($data !== null) {
                return new Session($id, $data, false);
            }
        }

        return new Session(Session::generateId(), [], true);
    }

    public function commit(Session $session, ResponseInterface $response): ResponseInterface
    {
        $expiresAt = time() + $this->lifetime();

        if ($session->isNew() || $session->isDirty()) {
            $this->storage->write($session->id(), $session->all(), $expiresAt);
        }

        $cookie = new Cookie(
            $this->cookieName(),
            $session->id(),
            $expiresAt,
            (string) ($this->config['path'] ?? '/'),
            (string) ($this->config['domain'] ?? ''),
            $this->secure,
            true,
            (string) ($this->config['same_site'] ?? 'Lax'),
        );

        return $response->withAddedHeader('Set-Cookie', $cookie->toHeader());
    }

    public function destroy(Session $session): void
    {
        $this->storage->delete($session->id());
    }

    public function cookieName(): string
    {
        $name = $this->config['name'] ?? self::DEFAULT_COOKIE;

        return is_string($name) && $name !== '' ? $name : self::DEFAULT_COOKIE;
    }

    private function lifetime(): int
    {
        $minutes = $this->config['lifetime'] ?? 120;

        return max(1, is_numeric($minutes) ? (int) $minutes : 120) * 60;
    }

    /**
     * File sessions are one file per visitor, and a visitor who never returns leaves the
     * file behind. PHP's own session handler deletes such files probabilistically, so do
     * the same here on the cadence given by $gcEvery. Other storages keep their own
     * housekeeping (array storage is per-process and needs none).
     */
    private function collectGarbage(): void
    {
        if ($this->gcEvery <= 0 || !$this->storage instanceof FileSessionStorage) {
            return;
        }

        try {
            if ($this->gcEvery > 1 && random_int(1, $this->gcEvery) !== 1) {
                return;
            }

            $this->storage->gc();
        } catch (Throwable) {
            // Session start must never fail because housekeeping could not run.
        }
    }

    private function resolveSecure(ServerRequestInterface $request): bool
    {
        if (array_key_exists('secure', $this->config) && $this->config['secure'] !== null) {
            return (bool) $this->config['secure'];
        }

        return $request->getUri()->getScheme() === 'https';
    }
}
