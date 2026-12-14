<?php

declare(strict_types=1);

namespace SmileCore\Notification;

/**
 * Keeps sent messages in memory. Useful in tests and local demos.
 */
final class ArrayMailer implements Mailer
{
    /**
     * @var list<array{to: string, message: MailMessage}>
     */
    private array $messages = [];

    public function send(string $to, MailMessage $message): void
    {
        $this->messages[] = ['to' => $to, 'message' => $message];
    }

    /**
     * @return list<array{to: string, message: MailMessage}>
     */
    public function messages(): array
    {
        return $this->messages;
    }

    public function flush(): void
    {
        $this->messages = [];
    }
}
