<?php

declare(strict_types=1);

namespace SmileCore\Http;

use SmileCore\Exception\SmileException;

/**
 * Keeps `http.trusted_proxies` in step with the official Cloudflare address ranges.
 *
 * Hanya daftar resmi Cloudflare yang diterima: setiap baris harus berupa blok CIDR yang
 * valid dan alamat network-nya harus tepat. Satu baris yang salah menghentikan seluruh
 * pembaruan, sehingga alamat di luar daftar tidak pernah ikut dipercaya.
 */
final class CloudflareRanges
{
    public const URL_V4 = 'https://www.cloudflare.com/ips-v4';

    public const URL_V6 = 'https://www.cloudflare.com/ips-v6';

    /** Batas atas jumlah rentang; daftar resmi jauh lebih pendek. */
    private const MAX_RANGES = 200;

    private const TIMEOUT = 10;

    /**
     * Unduh kedua daftar resmi dan gabungkan. Gagal bila salah satu famili IP tidak ada,
     * karena itu tanda sumber yang salah atau halaman yang berubah.
     *
     * @param (callable(string): string)|null $download
     *
     * @return list<string>
     */
    public static function fetch(?callable $download = null): array
    {
        $download ??= static fn (string $url): string => self::download($url);

        $ranges = self::parse($download(self::URL_V4) . "\n" . $download(self::URL_V6));

        $hasV4 = false;
        $hasV6 = false;

        foreach ($ranges as $range) {
            if (str_contains($range, ':')) {
                $hasV6 = true;
            } else {
                $hasV4 = true;
            }
        }

        if (!$hasV4 || !$hasV6) {
            throw new SmileException(
                'Daftar Cloudflare tidak memuat IPv4 dan IPv6 sekaligus. Sumber mungkin berubah; tidak ada yang ditulis.',
            );
        }

        return $ranges;
    }

    /**
     * Baca teks daftar: satu CIDR per baris, baris kosong dan baris `#` diabaikan.
     *
     * @return list<string>
     */
    public static function parse(string $body): array
    {
        $ranges = [];

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $range = self::normalize($line);

            if ($range === null) {
                throw new SmileException(sprintf(
                    'Baris "%s" bukan blok CIDR IPv4/IPv6 yang valid. Tidak ada yang ditulis.',
                    $line,
                ));
            }

            if (!in_array($range, $ranges, true)) {
                $ranges[] = $range;
            }
        }

        if ($ranges === []) {
            throw new SmileException('Daftar rentang kosong. Tidak ada yang ditulis.');
        }

        if (count($ranges) > self::MAX_RANGES) {
            throw new SmileException(sprintf(
                'Daftar berisi %d rentang, lebih dari batas %d. Sumber mungkin salah; tidak ada yang ditulis.',
                count($ranges),
                self::MAX_RANGES,
            ));
        }

        return $ranges;
    }

    /**
     * Isi file teks yang disimpan: header komentar, lalu satu CIDR per baris.
     *
     * @param list<string> $ranges
     */
    public static function text(array $ranges, ?string $updatedAt = null): string
    {
        $lines = [
            '# Rentang IP Cloudflare resmi. Dibuat oleh `php smile proxy:cloudflare --write`.',
            '# Jangan diedit tangan: jalankan ulang command untuk memperbarui.',
            '# Sumber: ' . self::URL_V4 . ' dan ' . self::URL_V6,
            '# Diperbarui: ' . ($updatedAt ?? date('c')),
            ...$ranges,
        ];

        return implode("\n", $lines) . "\n";
    }

    /**
     * Tulis daftar secara atomik. File lama diganti seluruhnya, jadi rentang yang sudah
     * ditarik Cloudflare tidak tertinggal.
     *
     * @param list<string> $ranges
     */
    public static function write(string $path, array $ranges, ?string $updatedAt = null): void
    {
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new SmileException(sprintf('Direktori "%s" tidak dapat dibuat.', $directory));
        }

        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (file_put_contents($temporary, self::text($ranges, $updatedAt)) === false) {
            throw new SmileException(sprintf('Tidak dapat menulis "%s".', $temporary));
        }

        @chmod($temporary, 0644);

        if (!rename($temporary, $path)) {
            @unlink($temporary);

            throw new SmileException(sprintf('Tidak dapat mengganti "%s".', $path));
        }
    }

    /**
     * Kembalikan bentuk kanonik `alamat/prefix`, atau null bila bukan network yang valid.
     */
    private static function normalize(string $range): ?string
    {
        $parts = explode('/', $range);

        if (count($parts) !== 2) {
            return null;
        }

        [$address, $bits] = $parts;

        if (preg_match('/^\d{1,3}$/', $bits) !== 1) {
            return null;
        }

        $binary = @inet_pton($address);

        if ($binary === false) {
            return null;
        }

        $bits = (int) $bits;
        $maxBits = strlen($binary) * 8;

        if ($bits > $maxBits) {
            return null;
        }

        // Alamat dengan bit host terisi bukan network; tolak agar tidak menebak maksudnya.
        if (self::network($binary, $bits) !== $binary) {
            return null;
        }

        $canonical = inet_ntop($binary);

        if ($canonical === false) {
            return null;
        }

        return $canonical . '/' . $bits;
    }

    private static function network(string $binary, int $bits): string
    {
        $network = '';

        for ($index = 0; $index < strlen($binary); $index++) {
            $remaining = $bits - $index * 8;

            if ($remaining >= 8) {
                $mask = 0xFF;
            } elseif ($remaining <= 0) {
                $mask = 0;
            } else {
                $mask = (0xFF << (8 - $remaining)) & 0xFF;
            }

            $network .= chr(ord($binary[$index]) & $mask);
        }

        return $network;
    }

    private static function download(string $url): string
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => self::TIMEOUT,
                'follow_location' => 1,
                'user_agent' => 'SmileCore proxy:cloudflare',
            ],
        ]);

        $body = @file_get_contents($url, false, $context);

        if (!is_string($body)) {
            throw new SmileException(sprintf(
                'Gagal mengunduh %s. Periksa koneksi server, atau unduh daftar itu sendiri lalu jalankan: php smile proxy:cloudflare --file=daftar.txt',
                $url,
            ));
        }

        return $body;
    }
}
