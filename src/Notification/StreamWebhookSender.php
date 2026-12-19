<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;

/**
 * Sends a webhook with PHP streams: no cURL extension required on shared hosting.
 *
 * Requests are POST only, never follow redirects, and refuse loopback/private literal hosts
 * unless `allow_private` is on. DNS resolution is checked as well, but a hostile DNS server
 * can still rebind between the check and the connection; pair webhooks with signed payloads
 * (see {@see WebhookChannel}) and do not point them at untrusted URLs.
 */
final class StreamWebhookSender implements WebhookSender
{
    public function __construct(
        private readonly int $timeoutSeconds = 5,
        private readonly bool $allowPrivateHosts = false,
    ) {
    }

    public function post(string $url, string $body, array $headers): int
    {
        $this->assertSafeUrl($url);

        $lines = ['Content-Type: application/json; charset=UTF-8', 'Content-Length: ' . strlen($body)];

        foreach ($headers as $name => $value) {
            if (preg_match('/^[A-Za-z0-9-]+$/', $name) !== 1 || preg_match('/[\r\n]/', $value) === 1) {
                throw new SmileException(sprintf('Header webhook tidak valid: "%s".', $name));
            }

            $lines[] = $name . ': ' . $value;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $lines),
                'content' => $body,
                'timeout' => max(1, $this->timeoutSeconds),
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
            ],
        ]);

        @file_get_contents($url, false, $context);
        $status = 0;
        $variables = get_defined_vars();
        $responseHeaders = $variables['http_response_header'] ?? null;

        if (is_array($responseHeaders)) {
            foreach ($responseHeaders as $header) {
                if (is_string($header) && preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $matches) === 1) {
                    $status = (int) $matches[1];
                }
            }
        }

        if ($status === 0) {
            throw new SmileException(sprintf(
                'Webhook tidak dapat dikirim ke %s. Periksa koneksi keluar server.',
                $this->displayUrl($url),
            ));
        }

        return $status;
    }

    private function assertSafeUrl(string $url): void
    {
        $parts = parse_url($url);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new SmileException('URL webhook tidak valid.');
        }

        $scheme = strtolower($parts['scheme']);

        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new SmileException('URL webhook harus http atau https.');
        }

        if ($this->allowPrivateHosts) {
            return;
        }

        $host = strtolower(trim($parts['host'], '[]'));

        if ($host === '' || str_contains($host, '%')) {
            throw new SmileException('Host webhook tidak valid.');
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            throw new ConfigurationException('Webhook ke host lokal ditolak. Aktifkan webhook.allow_private hanya untuk pengembangan.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $addresses = [$host];
        } else {
            if (preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/', $host) !== 1) {
                throw new SmileException('Host webhook tidak valid.');
            }

            $addresses = [];
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);

            if (is_array($records)) {
                foreach ($records as $record) {
                    $ip = $record['ip'] ?? $record['ipv6'] ?? null;

                    if (is_string($ip) && $ip !== '') {
                        $addresses[] = $ip;
                    }
                }
            }

            if ($addresses === []) {
                $ipv4 = @gethostbynamel($host);

                if (is_array($ipv4)) {
                    $addresses = $ipv4;
                }
            }

            if ($addresses === []) {
                throw new SmileException(sprintf('Host webhook %s tidak dapat di-resolve.', $host));
            }
        }

        foreach ($addresses as $address) {
            if ($this->isForbiddenAddress($address)) {
                throw new ConfigurationException(sprintf('Webhook ke alamat privat/reserved (%s) ditolak.', $address));
            }
        }
    }

    private function isForbiddenAddress(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return true;
        }

        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }

        $packed = @inet_pton($address);

        if ($packed === false) {
            return true;
        }

        if (strlen($packed) === 16) {
            // IPv4-mapped IPv6 (::ffff:127.0.0.1) must be checked as IPv4.
            if (substr($packed, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
                return $this->isForbiddenAddress((string) inet_ntop(substr($packed, 12)));
            }

            $first = ord($packed[0]);

            // Unique local fc00::/7 and link-local fe80::/10.
            if (($first & 0xfe) === 0xfc || ($first === 0xfe && (ord($packed[1]) & 0xc0) === 0x80)) {
                return true;
            }

            if ($packed === str_repeat("\0", 15) . "\1" || $packed === str_repeat("\0", 16)) {
                return true;
            }
        }

        return false;
    }

    private function displayUrl(string $url): string
    {
        $parts = parse_url($url);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return '(URL tidak valid)';
        }

        return $parts['scheme'] . '://' . $parts['host'] . ($parts['path'] ?? '');
    }
}
