<?php

declare(strict_types=1);

namespace SmileCore\Diagnostics;

final class Check
{
    public function __construct(
        public readonly string $name,
        public readonly DiagnosticStatus $status,
        public readonly string $detail,
    ) {
    }

    /**
     * @return array{name: string, status: string, detail: string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'status' => $this->status->value,
            'detail' => $this->detail,
        ];
    }
}
