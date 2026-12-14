<?php

declare(strict_types=1);

namespace SmileCore\Security;

use SmileCore\Session\Session;

/**
 * Synchronizer-token CSRF protection (blueprint §9.1, §13.1 no. 3).
 *
 * One token per session, compared with hash_equals(); a token is never rotated per request,
 * so a page with two forms keeps working and a stale tab still fails safely.
 */
final class Csrf
{
    public const SESSION_KEY = '_token';

    public const INPUT_NAME = '_token';

    public const HEADER_NAME = 'X-CSRF-TOKEN';

    public function token(Session $session): string
    {
        $token = $session->get(self::SESSION_KEY);

        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            $session->set(self::SESSION_KEY, $token);
        }

        return $token;
    }

    public function validate(Session $session, string $token): bool
    {
        $expected = $session->get(self::SESSION_KEY);

        return is_string($expected) && $expected !== '' && $token !== '' && hash_equals($expected, $token);
    }

    /**
     * Ready-to-echo hidden input for server-rendered forms.
     */
    public function field(Session $session): string
    {
        return sprintf(
            '<input type="hidden" name="%s" value="%s">',
            self::INPUT_NAME,
            htmlspecialchars($this->token($session), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        );
    }
}
