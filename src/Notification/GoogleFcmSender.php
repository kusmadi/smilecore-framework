<?php

declare(strict_types=1);

namespace SmileCore\Notification;

use SmileCore\Exception\ConfigurationException;
use SmileCore\Exception\SmileException;

/**
 * Pengirim FCM HTTP v1 dengan service account Google (JWT RS256).
 *
 * Memakai stream HTTP PHP dan openssl; tidak membutuhkan SDK atau paket tambahan.
 * Service account JSON sebaiknya disimpan di luar public/ dan path-nya diatur lewat
 * `notification.channels.fcm.service_account`.
 */
final class GoogleFcmSender implements FcmSender
{
    private string $cachedToken = '';

    private int $cachedUntil = 0;

    public function __construct(
        private readonly string $projectId,
        private readonly string $serviceAccountPath,
        private readonly int $timeoutSeconds = 10,
    ) {
    }

    public function send(array $message): int
    {
        $projectId = $this->projectId;
        $account = $this->serviceAccount();

        if ($projectId === '') {
            $projectId = is_string($account['project_id'] ?? null) ? $account['project_id'] : '';
        }

        if ($projectId === '') {
            throw new ConfigurationException('notification.channels.fcm.project_id wajib diisi.');
        }

        $accessToken = $this->accessToken($account);
        $body = json_encode(['message' => $message], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $response = $this->request(
            'POST',
            'https://fcm.googleapis.com/v1/projects/' . rawurlencode($projectId) . '/messages:send',
            $body,
            [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json',
            ],
        );

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new SmileException(sprintf('FCM menolak notifikasi (HTTP %d).', $response['status']));
        }

        return $response['status'];
    }

    /**
     * @param array<string, mixed> $account
     */
    private function accessToken(array $account): string
    {
        if ($this->cachedToken !== '' && time() < $this->cachedUntil - 60) {
            return $this->cachedToken;
        }

        $clientEmail = $account['client_email'] ?? null;
        $privateKey = $account['private_key'] ?? null;
        $tokenUri = $account['token_uri'] ?? 'https://oauth2.googleapis.com/token';

        if (!is_string($clientEmail) || $clientEmail === '' || !is_string($privateKey) || $privateKey === '' || !is_string($tokenUri)) {
            throw new ConfigurationException('Service account FCM tidak memuat client_email/private_key yang valid.');
        }

        $now = time();
        $header = self::base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = self::base64Url(json_encode([
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));
        $unsigned = $header . '.' . $claims;

        if (!openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new ConfigurationException('Kunci privat service account FCM tidak dapat dipakai.');
        }

        $assertion = $unsigned . '.' . self::base64Url($signature);
        $response = $this->request(
            'POST',
            $tokenUri,
            http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ], '', '&', PHP_QUERY_RFC3986),
            ['Content-Type: application/x-www-form-urlencoded'],
        );

        if ($response['status'] !== 200) {
            throw new SmileException(sprintf('Google menolak token FCM (HTTP %d).', $response['status']));
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($response['body'], true);
        $token = $decoded['access_token'] ?? null;

        if (!is_string($token) || $token === '') {
            throw new SmileException('Respons token FCM tidak memuat access_token.');
        }

        $this->cachedToken = $token;
        $this->cachedUntil = $now + (is_numeric($decoded['expires_in'] ?? null) ? (int) $decoded['expires_in'] : 3600);

        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    private function serviceAccount(): array
    {
        $path = $this->serviceAccountPath;

        if ($path === '') {
            throw new ConfigurationException('notification.channels.fcm.service_account wajib berisi path file service account.');
        }

        if (!is_file($path)) {
            throw new ConfigurationException(sprintf('File service account FCM tidak ditemukan: %s', $path));
        }

        $contents = (string) file_get_contents($path);
        /** @var array<string, mixed>|null $account */
        $account = json_decode($contents, true);

        if (!is_array($account)) {
            throw new ConfigurationException('File service account FCM harus JSON yang valid.');
        }

        return $account;
    }

    /**
     * @param list<string> $headers
     *
     * @return array{status: int, body: string}
     */
    private function request(string $method, string $url, string $body, array $headers): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers) . "\r\nContent-Length: " . strlen($body),
                'content' => $body,
                'timeout' => max(1, $this->timeoutSeconds),
                'ignore_errors' => true,
                'follow_location' => 0,
            ],
        ]);

        $responseBody = @file_get_contents($url, false, $context);
        $variables = get_defined_vars();
        $responseHeaders = $variables['http_response_header'] ?? [];
        $status = 0;

        if (is_array($responseHeaders)) {
            foreach ($responseHeaders as $header) {
                if (is_string($header) && preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $matches) === 1) {
                    $status = (int) $matches[1];
                }
            }
        }

        if ($status === 0) {
            throw new SmileException('Tidak dapat terhubung ke layanan FCM. Periksa koneksi keluar server.');
        }

        return ['status' => $status, 'body' => is_string($responseBody) ? $responseBody : ''];
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
