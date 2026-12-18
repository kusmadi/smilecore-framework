<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use Psr\Container\ContainerInterface;
use SmileCore\Exception\ConfigurationException;

/**
 * Resolves channel names to instances from `config/notification.php`.
 *
 * Built-in channels: mail, database, webhook, fcm, whatsapp. Any other name must define a `class` that
 * implements {@see NotificationChannel}; it is resolved through the container, so a vendor
 * adapter can take its own dependencies.
 */
final class NotificationManager
{
    /**
     * @var array<string, NotificationChannel>
     */
    private array $resolved = [];

    /**
     * @param array<string, mixed> $channels
     */
    public function __construct(
        private readonly array $channels,
        private readonly ContainerInterface $container,
        private readonly Mailer $mailer,
        private readonly NotificationStore $store,
        private readonly WebhookSender $webhookSender,
        private readonly ?FcmSender $fcmSender = null,
    ) {
    }

    public function channel(string $name): NotificationChannel
    {
        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }

        $config = $this->channels[$name] ?? null;

        if (!is_array($config)) {
            throw new ConfigurationException(sprintf('Channel notifikasi "%s" tidak terdefinisi di config/notification.php.', $name));
        }

        $channel = $this->make($name, $config);
        $this->resolved[$name] = $channel;

        return $channel;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_values(array_filter(array_keys($this->channels), static fn (int|string $name): bool => is_string($name)));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function make(string $name, array $config): NotificationChannel
    {
        $driver = $config['driver'] ?? $name;

        if (!is_string($driver) || $driver === '') {
            throw new ConfigurationException(sprintf('notification.channels.%s.driver harus string.', $name));
        }

        return match ($driver) {
            'mail' => new MailChannel($this->mailer),
            'database' => new DatabaseChannel($this->store),
            'webhook' => new WebhookChannel(
                $this->webhookSender,
                isset($config['secret']) && is_string($config['secret']) ? $config['secret'] : '',
            ),
            'fcm' => new FcmChannel($this->fcmSender ?? throw new ConfigurationException(
                'FcmSender belum terdaftar; daftarkan NotificationServiceProvider atau binding FcmSender.',
            )),
            'whatsapp' => new WhatsAppChannel(
                $this->webhookSender,
                isset($config['phone_number_id']) && is_string($config['phone_number_id']) ? $config['phone_number_id'] : '',
                isset($config['token']) && is_string($config['token']) ? $config['token'] : '',
                isset($config['api_version']) && is_string($config['api_version']) && $config['api_version'] !== '' ? $config['api_version'] : 'v20.0',
            ),
            default => $this->custom($name, $driver, $config),
        };
    }

    /**
     * @param array<string, mixed> $config
     */
    private function custom(string $name, string $driver, array $config): NotificationChannel
    {
        $class = $config['class'] ?? $driver;

        if (!is_string($class) || !class_exists($class)) {
            throw new ConfigurationException(sprintf(
                'Channel notifikasi "%s" memakai driver "%s" yang tidak dikenal dan class tidak ditemukan.',
                $name,
                $driver,
            ));
        }

        $instance = $this->container->has($class) ? $this->container->get($class) : new $class();

        if (!$instance instanceof NotificationChannel) {
            throw new ConfigurationException(sprintf('Class channel "%s" harus mengimplementasikan %s.', $class, NotificationChannel::class));
        }

        return $instance;
    }
}
