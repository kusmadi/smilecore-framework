<?php

declare(strict_types=1);

namespace SmileCore\Diagnostics;

final class Report
{
    /**
     * @param list<Check> $checks
     */
    public function __construct(private readonly array $checks)
    {
    }

    /**
     * @return list<Check>
     */
    public function checks(): array
    {
        return $this->checks;
    }

    public function hasFailures(): bool
    {
        return $this->count(DiagnosticStatus::Fail) > 0;
    }

    public function hasWarnings(): bool
    {
        return $this->count(DiagnosticStatus::Warn) > 0;
    }

    public function count(DiagnosticStatus $status): int
    {
        return count(array_filter(
            $this->checks,
            static fn (Check $check): bool => $check->status === $status,
        ));
    }

    /**
     * @return array{status: string, ok: int, warn: int, fail: int, checks: list<array{name: string, status: string, detail: string}>}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->hasFailures() ? DiagnosticStatus::Fail->value : DiagnosticStatus::Ok->value,
            'ok' => $this->count(DiagnosticStatus::Ok),
            'warn' => $this->count(DiagnosticStatus::Warn),
            'fail' => $this->count(DiagnosticStatus::Fail),
            'checks' => array_map(static fn (Check $check): array => $check->toArray(), $this->checks),
        ];
    }
}
