<?php

declare(strict_types=1);

namespace SmileCore\Storage;

use Closure;
use SmileCore\Exception\ConfigurationException;
use SmileCore\Storage\Exception\InvalidPathException;

/**
 * S3-compatible object storage disk using AWS Signature Version 4 over PHP streams.
 *
 * No SDK or curl extension is required. The endpoint uses path-style addressing
 * (`<endpoint>/<bucket>/<key>`), which works with AWS S3 and compatible providers such as
 * MinIO or Wasabi. `$transport` lets tests inspect requests without network access.
 */
final class S3Disk extends Disk
{
    /**
     * @var Closure(string, string, array<string, string>, string): array{status: int, headers?: array<string, string>, body?: string}|null
     */
    private ?Closure $transport;

    /**
     * @param array<string, mixed> $config
     * @param (Closure(string, string, array<string, string>, string): array{status: int, headers?: array<string, string>, body?: string})|null $transport
     */
    public function __construct(
        private readonly array $config,
        string $name = 's3',
        ?string $urlPrefix = null,
        ?Closure $transport = null,
    ) {
        $bucket = $this->required('bucket');
        $this->required('region');
        $this->required('key');
        $this->required('secret');

        if ($bucket === '' || preg_match('/^[A-Za-z0-9._-]+$/', $bucket) !== 1) {
            throw new ConfigurationException('storage.disks.*.bucket tidak valid.');
        }

        parent::__construct('', $name, $urlPrefix);
        $this->transport = $transport;
    }

    public function put(string $path, string $contents): string
    {
        $relative = $this->normalizePath($path);
        $response = $this->request('PUT', $relative, $contents);

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new InvalidPathException(sprintf(
                'Gagal menulis objek S3 "%s" (HTTP %d).',
                $relative,
                $response['status'],
            ));
        }

        return $relative;
    }

    public function read(string $path): ?string
    {
        $relative = $this->normalizePath($path);
        $response = $this->request('GET', $relative);

        if ($response['status'] === 404) {
            return null;
        }

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new InvalidPathException(sprintf(
                'Gagal membaca objek S3 "%s" (HTTP %d).',
                $relative,
                $response['status'],
            ));
        }

        return $response['body'] ?? '';
    }

    public function exists(string $path): bool
    {
        $relative = $this->normalizePath($path);
        $response = $this->request('HEAD', $relative);

        return $response['status'] >= 200 && $response['status'] < 300;
    }

    public function delete(string $path): bool
    {
        $relative = $this->normalizePath($path);
        $response = $this->request('DELETE', $relative);

        return $response['status'] >= 200 && $response['status'] < 300;
    }

    public function size(string $path): ?int
    {
        $relative = $this->normalizePath($path);
        $response = $this->request('HEAD', $relative);

        if ($response['status'] < 200 || $response['status'] >= 300) {
            return null;
        }

        $headers = $this->normalizeHeaders($response['headers'] ?? []);
        $length = $headers['content-length'] ?? null;

        return is_string($length) && ctype_digit($length) ? (int) $length : null;
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function request(string $method, string $relative, string $body = ''): array
    {
        $url = $this->objectUrl($relative);
        $parts = parse_url($url);

        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            throw new ConfigurationException('storage.disks.*.endpoint bukan URL yang valid.');
        }

        $host = (string) $parts['host'] . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        $path = isset($parts['path']) && $parts['path'] !== '' ? $parts['path'] : '/';
        $amzDate = gmdate('Ymd\THis\Z');
        $date = substr($amzDate, 0, 8);
        $payloadHash = hash('sha256', $body);
        $region = $this->required('region');
        /** @var array<string, string> $headers */
        $headers = [
            'host' => $host,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
        ];
        $token = $this->config['session_token'] ?? null;

        if (is_string($token) && $token !== '') {
            $headers['x-amz-security-token'] = $token;
        }

        $signedHeaders = array_keys($headers);
        sort($signedHeaders);
        $canonicalHeaders = '';

        foreach ($signedHeaders as $name) {
            $canonicalHeaders .= $name . ':' . trim($headers[$name]) . "\n";
        }

        $canonicalRequest = implode("\n", [
            $method,
            $this->encodePath($path),
            '',
            $canonicalHeaders,
            implode(';', $signedHeaders),
            $payloadHash,
        ]);
        $scope = $date . '/' . $region . '/s3/aws4_request';
        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $amzDate,
            $scope,
            hash('sha256', $canonicalRequest),
        ]);
        $signingKey = hash_hmac('sha256', $date, 'AWS4' . $this->required('secret'), true);
        $signingKey = hash_hmac('sha256', $region, $signingKey, true);
        $signingKey = hash_hmac('sha256', 's3', $signingKey, true);
        $signingKey = hash_hmac('sha256', 'aws4_request', $signingKey, true);
        $signature = hash_hmac('sha256', $stringToSign, $signingKey);
        $headers['authorization'] = sprintf(
            'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
            $this->required('key'),
            $scope,
            implode(';', $signedHeaders),
            $signature,
        );

        if ($this->transport instanceof Closure) {
            $response = ($this->transport)($method, $url, $headers, $body);
        } else {
            $response = $this->send($method, $url, $headers, $body);
        }

        if (!is_array($response) || !isset($response['status']) || !is_numeric($response['status'])) {
            throw new ConfigurationException('Transport S3 tidak mengembalikan status HTTP yang valid.');
        }

        /** @var array<string, string> $responseHeaders */
        $responseHeaders = [];
        $rawHeaders = $response['headers'] ?? [];

        if (is_array($rawHeaders)) {
            foreach ($rawHeaders as $name => $value) {
                if (is_string($value)) {
                    $responseHeaders[(string) $name] = $value;
                }
            }
        }

        return [
            'status' => (int) $response['status'],
            'headers' => $responseHeaders,
            'body' => is_string($response['body'] ?? null) ? $response['body'] : '',
        ];
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function send(string $method, string $url, array $headers, string $body): array
    {
        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $lines),
            'content' => $body,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => max(0.1, is_numeric($this->config['timeout'] ?? null) ? (float) $this->config['timeout'] : 10.0),
        ]]);
        $data = @file_get_contents($url, false, $context);
        $rawHeaders = http_get_last_response_headers();

        if ($data === false && $rawHeaders === null) {
            throw new ConfigurationException('Permintaan S3 gagal: endpoint tidak dapat dihubungi.');
        }

        $status = 0;
        $responseHeaders = [];

        foreach ($rawHeaders ?? [] as $line) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $line, $matches) === 1) {
                $status = (int) $matches[1];
                $responseHeaders = [];
                continue;
            }

            $position = strpos($line, ':');

            if ($position !== false) {
                $responseHeaders[strtolower(trim(substr($line, 0, $position)))] = trim(substr($line, $position + 1));
            }
        }

        return [
            'status' => $status,
            'headers' => $responseHeaders,
            'body' => is_string($data) ? $data : '',
        ];
    }

    private function objectUrl(string $relative): string
    {
        $endpoint = rtrim($this->required('endpoint'), '/');

        return $endpoint . '/' . rawurlencode($this->required('bucket')) . '/' . $this->encodePath($relative);
    }

    private function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', trim($path, '/'))));
    }

    private function required(string $key): string
    {
        $value = match ($key) {
            'endpoint' => $this->config[$key] ?? 'https://s3.' . (is_string($this->config['region'] ?? null) ? $this->config['region'] : '') . '.amazonaws.com',
            default => $this->config[$key] ?? null,
        };

        if (!is_string($value) || $value === '') {
            throw new ConfigurationException(sprintf('storage.disks.*.%s wajib diisi untuk driver s3.', $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $headers
     *
     * @return array<string, string>
     */
    private function normalizeHeaders(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            if (is_string($value)) {
                $normalized[strtolower((string) $name)] = $value;
            }
        }

        return $normalized;
    }

    private function normalizePath(string $path): string
    {
        if (str_contains($path, "\0") || str_contains($path, '\\') || str_starts_with($path, '/')) {
            throw InvalidPathException::forPath($path);
        }

        $relative = trim($path, '/');

        if ($relative === '' || preg_match('/^[A-Za-z0-9._\-\/]+$/', $relative) !== 1) {
            throw InvalidPathException::forPath($path);
        }

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw InvalidPathException::forPath($path);
            }
        }

        return $relative;
    }
}
