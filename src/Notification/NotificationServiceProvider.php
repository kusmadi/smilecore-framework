<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use Psr\Container\ContainerInterface;
use SmileCore\Database\Connection\Connection;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Foundation\ServiceProvider;

/**
 * Binds mail, database notifications, webhooks, and the channel registry
 * from `config/notification.php`.
 */
final class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $container = $this->app->container();

        $container->singleton(Mailer::class, fn (): Mailer => $this->mailer());
        $container->singleton(
            NotificationStore::class,
            fn (ContainerInterface $c): NotificationStore => new DatabaseNotificationStore(
                $c->get(Connection::class),
                $this->table(),
            ),
        );
        $container->singleton(
            WebhookSender::class,
            function (): WebhookSender {
                $config = $this->channelConfig('webhook');

                return new StreamWebhookSender(
                    $this->intValue($config, 'timeout', 5),
                    ($config['allow_private'] ?? false) === true,
                );
            },
        );
        $container->singleton(
            FcmSender::class,
            function (): FcmSender {
                $config = $this->channelConfig('fcm');
                $serviceAccount = $this->stringValue($config, 'service_account', '');

                if ($serviceAccount !== '' && !str_starts_with($serviceAccount, '/') && !preg_match('#^[A-Za-z]:[\\\\/]#', $serviceAccount)) {
                    if (str_contains($serviceAccount, '..')) {
                        throw new ConfigurationException('notification.channels.fcm.service_account harus path relatif di dalam proyek.');
                    }

                    $serviceAccount = rtrim($this->app->basePath(), '/') . '/' . ltrim($serviceAccount, '/');
                }

                return new GoogleFcmSender(
                    $this->stringValue($config, 'project_id', ''),
                    $serviceAccount,
                    $this->intValue($config, 'timeout', 10),
                );
            },
        );
        $container->singleton(
            NotificationManager::class,
            function (ContainerInterface $c): NotificationManager {
                $mailer = $c->get(Mailer::class);
                $store = $c->get(NotificationStore::class);
                $sender = $c->get(WebhookSender::class);
                $fcm = $c->get(FcmSender::class);

                if (!$mailer instanceof Mailer || !$store instanceof NotificationStore || !$sender instanceof WebhookSender || !$fcm instanceof FcmSender) {
                    throw new ConfigurationException('Binding notifikasi tidak valid.');
                }

                return new NotificationManager(
                    (array) $this->app->config('notification.channels', []),
                    $c,
                    $mailer,
                    $store,
                    $sender,
                    $fcm,
                );
            },
        );
        $container->singleton(Notifier::class, static function (ContainerInterface $c): Notifier {
            $manager = $c->get(NotificationManager::class);

            if (!$manager instanceof NotificationManager) {
                throw new ConfigurationException('Binding NotificationManager tidak valid.');
            }

            return new Notifier($manager);
        });
    }

    private function mailer(): Mailer
    {
        $config = $this->channelConfig('mail');
        $transport = $this->stringValue($config, 'transport', 'log');

        return match ($transport) {
            'log' => new LogMailer($this->path($this->stringValue($config, 'path', 'storage/logs/mail.log'))),
            'mail' => new NativeMailMailer(
                $this->stringValue($config, 'from', 'no-reply@localhost'),
                $this->stringValue($config, 'from_name', ''),
            ),
            'array' => new ArrayMailer(),
            default => throw new ConfigurationException(sprintf(
                'notification.channels.mail.transport "%s" tidak dikenal. Gunakan "log", "mail", atau "array".',
                $transport,
            )),
        };
    }

    private function table(): string
    {
        return $this->stringValue($this->channelConfig('database'), 'table', 'notifications');
    }

    /**
     * @return array<string, mixed>
     */
    private function channelConfig(string $name): array
    {
        $config = $this->app->config('notification.channels.' . $name, []);

        return is_array($config) ? $config : [];
    }

    private function path(string $relative): string
    {
        if (str_contains($relative, '..')) {
            throw new ConfigurationException('notification.channels.mail.path harus path relatif di dalam proyek.');
        }

        return str_starts_with($relative, '/')
            ? $relative
            : rtrim($this->app->basePath(), '/') . '/' . ltrim($relative, '/');
    }

    /**
     * @param array<string, mixed> $values
     */
    private function stringValue(array $values, string $key, string $default): string
    {
        $value = $values[$key] ?? $default;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function intValue(array $values, string $key, int $default): int
    {
        $value = $values[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }
}
