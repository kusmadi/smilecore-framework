<?php

declare(strict_types=1);

namespace SmileCore\Cache;

use Closure;
use SmileCore\Exception\ConfigurationException;

/**
 * Redis cache store using RESP over PHP streams, so no extension or client package is needed.
 *
 * Values are serialized like FileStore. `$transport` exists for tests; production uses a
 * TCP/TLS socket to the configured host.
 */
final class RedisStore implements Store
{
    /**
     * @var Closure(list<string>): mixed|null
     */
    private ?Closure $transport;

    /** @var resource|null */
    private mixed $socket = null;

    private bool $connected = false;

    /**
     * @param array<string, mixed> $config
     * @param (Closure(list<string>): mixed)|null $transport
     */
    public function __construct(
        private readonly array $config = [],
        ?Closure $transport = null,
    ) {
        $this->transport = $transport;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $payload = $this->command(['GET', $key]);

        if (!is_string($payload)) {
            return $default;
        }

        $value = @unserialize($payload, ['allowed_classes' => false]);

        if ($value === false && $payload !== 'b:0;') {
            return $default;
        }

        return $value;
    }

    public function put(string $key, mixed $value, int $seconds): void
    {
        $payload = serialize($value);

        if ($seconds > 0) {
            $this->command(['SETEX', $key, (string) $seconds, $payload]);
        } else {
            $this->command(['SET', $key, $payload]);
        }
    }

    public function forget(string $key): bool
    {
        $deleted = $this->command(['DEL', $key]);

        return is_int($deleted) && $deleted > 0;
    }

    public function has(string $key): bool
    {
        return (int) $this->command(['EXISTS', $key]) === 1;
    }

    public function flush(): void
    {
        $pattern = $this->keyPrefix() . ':*';
        $cursor = '0';

        do {
            $reply = $this->command(['SCAN', $cursor, 'MATCH', $pattern, 'COUNT', '200']);

            if (!is_array($reply) || count($reply) !== 2 || !is_array($reply[1])) {
                throw new ConfigurationException('Balasan SCAN Redis tidak valid.');
            }

            $cursor = is_scalar($reply[0]) ? (string) $reply[0] : '0';
            $keys = array_values(array_filter($reply[1], static fn (mixed $key): bool => is_string($key)));

            if ($keys !== []) {
                $this->command(array_merge(['DEL'], $keys));
            }
        } while ($cursor !== '0');
    }

    public function increment(string $key, int $amount = 1, int $seconds = 3600): int
    {
        $current = $this->get($key, 0);
        $next = (is_int($current) ? $current : (int) (is_numeric($current) ? $current : 0)) + $amount;

        $this->put($key, $next, $seconds);

        return $next;
    }

    private const WINDOW_SCRIPT = <<<'LUA'
local raw = redis.call('GET', KEYS[1])
local now = tonumber(ARGV[1])
local ttl = tonumber(ARGV[2])
local attempts = 1
local reset_at = now + ttl
if raw then
  local ok, current = pcall(cjson.decode, raw)
  if ok and type(current) == 'table' then
    local a = tonumber(current['attempts'])
    local r = tonumber(current['reset_at'])
    if a and r and r > now then
      attempts = a + 1
      reset_at = r
    end
  end
end
local remaining = reset_at - now
if remaining < 1 then remaining = 1 end
local payload = cjson.encode({attempts = attempts, reset_at = reset_at})
redis.call('SETEX', KEYS[1], remaining, payload)
return payload
LUA;

    /**
     * @return array{attempts: int, resetAt: int}
     */
    public function incrementWindow(string $key, int $seconds): array
    {
        $payload = $this->command([
            'EVAL',
            self::WINDOW_SCRIPT,
            '1',
            $key,
            (string) time(),
            (string) max(1, $seconds),
        ]);

        if (!is_string($payload)) {
            throw new ConfigurationException('Balasan EVAL Redis tidak valid.');
        }

        $decoded = json_decode($payload, true);

        if (!is_array($decoded) || !is_numeric($decoded['attempts'] ?? null) || !is_numeric($decoded['reset_at'] ?? null)) {
            throw new ConfigurationException('Balasan EVAL Redis tidak memuat hitungan.');
        }

        return [
            'attempts' => (int) $decoded['attempts'],
            'resetAt' => (int) $decoded['reset_at'],
        ];
    }

    /**
     * @param list<string> $arguments
     */
    private function command(array $arguments): mixed
    {
        if ($this->transport instanceof Closure) {
            return ($this->transport)($arguments);
        }

        if (!$this->connected) {
            $this->connect();
            $this->connected = true;
        }

        $this->write($arguments);

        return $this->readReply();
    }

    private function connect(): void
    {
        $host = $this->stringConfig('host', '127.0.0.1');
        $port = max(1, $this->intConfig('port', 6379));
        $timeout = max(0.1, $this->floatConfig('timeout', 2.0));
        $tls = $this->config['tls'] ?? false;
        $scheme = $tls === true ? 'tls' : 'tcp';
        $socket = @stream_socket_client(
            sprintf('%s://%s:%d', $scheme, $host, $port),
            $errno,
            $error,
            $timeout,
        );

        if (!is_resource($socket)) {
            throw new ConfigurationException(sprintf(
                'Tidak dapat terhubung ke Redis %s:%d (%s).',
                $host,
                $port,
                $error !== '' ? $error : 'errno ' . $errno,
            ));
        }

        stream_set_timeout($socket, (int) ceil($timeout));
        $this->socket = $socket;

        $password = $this->config['password'] ?? null;

        if (is_string($password) && $password !== '') {
            $this->command(['AUTH', $password]);
        }

        $database = $this->intConfig('database', 0);

        if ($database > 0) {
            $this->command(['SELECT', (string) $database]);
        }
    }

    /**
     * @param list<string> $arguments
     */
    private function write(array $arguments): void
    {
        if (!is_resource($this->socket)) {
            throw new ConfigurationException('Koneksi Redis belum terbuka.');
        }

        $payload = '*' . count($arguments) . "\r\n";

        foreach ($arguments as $argument) {
            $payload .= '$' . strlen($argument) . "\r\n" . $argument . "\r\n";
        }

        $length = strlen($payload);
        $written = 0;

        while ($written < $length) {
            $chunk = @fwrite($this->socket, substr($payload, $written));

            if ($chunk === false || $chunk === 0) {
                $this->close();
                throw new ConfigurationException('Gagal menulis perintah ke Redis.');
            }

            $written += $chunk;
        }
    }

    private function readReply(): mixed
    {
        if (!is_resource($this->socket)) {
            throw new ConfigurationException('Koneksi Redis tertutup.');
        }

        $line = fgets($this->socket);

        if ($line === false || $line === '') {
            $this->close();
            throw new ConfigurationException('Redis menutup koneksi atau tidak memberi balasan.');
        }

        $type = $line[0];
        $payload = rtrim(substr($line, 1), "\r\n");

        if ($type === '+') {
            return $payload;
        }

        if ($type === '-') {
            throw new ConfigurationException(sprintf('Redis error: %s', $payload));
        }

        if ($type === ':') {
            return (int) $payload;
        }

        if ($type === '$') {
            $length = (int) $payload;

            if ($length < 0) {
                return null;
            }

            $data = '';

            while (strlen($data) < $length + 2) {
                $chunk = fread($this->socket, max(1, $length + 2 - strlen($data)));

                if ($chunk === false || $chunk === '') {
                    $this->close();
                    throw new ConfigurationException('Balasan Redis terpotong.');
                }

                $data .= $chunk;
            }

            return substr($data, 0, $length);
        }

        if ($type === '*') {
            $count = (int) $payload;

            if ($count < 0) {
                return null;
            }

            $items = [];

            for ($i = 0; $i < $count; $i++) {
                $items[] = $this->readReply();
            }

            return $items;
        }

        $this->close();
        throw new ConfigurationException('Tipe balasan Redis tidak dikenal.');
    }

    private function stringConfig(string $key, string $default): string
    {
        $value = $this->config[$key] ?? $default;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    private function intConfig(string $key, int $default): int
    {
        $value = $this->config[$key] ?? $default;

        return is_numeric($value) ? (int) $value : $default;
    }

    private function floatConfig(string $key, float $default): float
    {
        $value = $this->config[$key] ?? $default;

        return is_numeric($value) ? (float) $value : $default;
    }

    private function keyPrefix(): string
    {
        $prefix = $this->config['prefix'] ?? 'smile';

        return is_string($prefix) && $prefix !== '' ? $prefix : 'smile';
    }

    public function __destruct()
    {
        $this->close();
    }

    private function close(): void
    {
        if (is_resource($this->socket)) {
            @fclose($this->socket);
        }

        $this->socket = null;
        $this->connected = false;
    }
}
