<?php

declare(strict_types=1);

namespace SmileCore\Notification;

/**
 * Plain-text mail content. A transport decides how it is delivered; the framework does not
 * lock an application to one email vendor (blueprint §36).
 */
final class MailMessage
{
    /**
     * @param list<string> $lines
     */
    public function __construct(
        public readonly string $subject,
        public readonly array $lines = [],
        public readonly ?string $actionText = null,
        public readonly ?string $actionUrl = null,
    ) {
    }

    public function body(): string
    {
        $parts = $this->lines;

        if ($this->actionText !== null && $this->actionUrl !== null) {
            $parts[] = sprintf('%s: %s', $this->actionText, $this->actionUrl);
        }

        return implode("\n", $parts);
    }
}
