<?php

declare(strict_types=1);

namespace SmileCore\Notification;

/**
 * HTTP boundary for webhook delivery, so tests can assert payloads without network access.
 */
interface WebhookSender
{
    /**
     * @param array<string, string> $headers
     *
     * @return int HTTP status code
     */
    public function post(string $url, string $body, array $headers): int;
}
