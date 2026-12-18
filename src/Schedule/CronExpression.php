<?php

declare(strict_types=1);

namespace SmileCore\Schedule;

use SmileCore\Exception\ConfigurationException;

/**
 * Ekspresi cron lima field standar: menit jam tanggal bulan hari-minggu.
 *
 * Mendukung `*`, daftar `1,2`, rentang `1-5`, dan langkah `*\/15` atau `1-10/2`.
 * Hari minggu 0 dan 7 sama-sama Minggu. Bila tanggal dan hari-minggu sama-sama dibatasi,
 * salah satu yang cocok sudah cukup (perilaku cron standar).
 */
final class CronExpression
{
    private const RANGES = [
        0 => [0, 59],
        1 => [0, 23],
        2 => [1, 31],
        3 => [1, 12],
        4 => [0, 7],
    ];

    /**
     * @var list<string>
     */
    private readonly array $fields;

    public function __construct(private readonly string $expression)
    {
        $fields = preg_split('/\s+/', trim($expression)) ?: [];

        if (count($fields) !== 5) {
            throw new ConfigurationException(sprintf(
                'Ekspresi cron "%s" harus memiliki 5 field (menit jam tanggal bulan hari).',
                $expression,
            ));
        }

        foreach ($fields as $index => $field) {
            $this->validateField($field, $index, $expression);
        }

        /** @var list<string> $fields */
        $this->fields = $fields;
    }

    public function expression(): string
    {
        return $this->expression;
    }

    public function matches(?int $timestamp = null): bool
    {
        $timestamp ??= time();
        $minute = (int) date('i', $timestamp);
        $hour = (int) date('G', $timestamp);
        $day = (int) date('j', $timestamp);
        $month = (int) date('n', $timestamp);
        $weekday = (int) date('w', $timestamp);

        $minuteMatch = $this->matchesField($this->fields[0], $minute, 0);
        $hourMatch = $this->matchesField($this->fields[1], $hour, 1);
        $monthMatch = $this->matchesField($this->fields[3], $month, 3);
        $dayRestricted = trim($this->fields[2]) !== '*';
        $weekdayRestricted = trim($this->fields[4]) !== '*';
        $dayMatch = $dayRestricted ? $this->matchesField($this->fields[2], $day, 2) : true;
        $weekdayMatch = $weekdayRestricted ? $this->matchesField($this->fields[4], $weekday, 4) : true;

        if ($dayRestricted && $weekdayRestricted) {
            $dateMatch = $dayMatch || $weekdayMatch;
        } else {
            $dateMatch = $dayMatch && $weekdayMatch;
        }

        return $minuteMatch && $hourMatch && $monthMatch && $dateMatch;
    }

    private function validateField(string $field, int $index, string $expression): void
    {
        if ($field === '') {
            throw new ConfigurationException(sprintf('Ekspresi cron "%s" memiliki field kosong.', $expression));
        }

        foreach (explode(',', $field) as $part) {
            if (preg_match('/^(\*|[0-9]+(?:-[0-9]+)?)(?:\/([0-9]+))?$/', $part, $matches) !== 1) {
                throw new ConfigurationException(sprintf(
                    'Field cron "%s" pada "%s" tidak valid.',
                    $field,
                    $expression,
                ));
            }

            [$min, $max] = self::RANGES[$index];

            if ($matches[1] === '*') {
                $low = $min;
                $high = $max;
            } elseif (str_contains($matches[1], '-')) {
                $bounds = explode('-', $matches[1], 2);
                $low = (int) $bounds[0];
                $high = (int) $bounds[1];
            } else {
                $low = (int) $matches[1];
                $high = $low;
            }

            if ($low < $min || $high > $max || $low > $high) {
                throw new ConfigurationException(sprintf(
                    'Nilai "%s" di luar rentang %d-%d pada ekspresi cron "%s".',
                    $part,
                    $min,
                    $max,
                    $expression,
                ));
            }

            if (isset($matches[2]) && (int) $matches[2] < 1) {
                throw new ConfigurationException(sprintf(
                    'Langkah pada "%s" harus >= 1 di ekspresi cron "%s".',
                    $part,
                    $expression,
                ));
            }
        }
    }

    private function matchesField(string $field, int $value, int $index): bool
    {
        [$min, $max] = self::RANGES[$index];
        // Minggu ditulis 0 atau 7 di cron; date('w') mengembalikan 0 untuk Minggu.
        $candidates = $index === 4 && $value === 0 ? [0, 7] : [$value];

        foreach (explode(',', $field) as $part) {
            $step = 1;

            if (str_contains($part, '/')) {
                [$part, $stepValue] = explode('/', $part, 2);
                $step = max(1, (int) $stepValue);
            }

            if ($part === '*') {
                $low = $min;
                $high = $max;
            } elseif (str_contains($part, '-')) {
                [$lowValue, $highValue] = explode('-', $part, 2);
                $low = (int) $lowValue;
                $high = (int) $highValue;
            } else {
                $low = (int) $part;
                $high = $low;
            }

            foreach ($candidates as $candidate) {
                if ($candidate >= $low && $candidate <= $high && ($candidate - $low) % $step === 0) {
                    return true;
                }
            }
        }

        return false;
    }
}
