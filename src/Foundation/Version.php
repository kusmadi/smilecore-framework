<?php

declare(strict_types=1);

namespace SmileCore\Foundation;

/**
 * Single source of truth for the SmileCore version.
 *
 * The version follows D18 and ADR-0016: `0.x` until the framework gate
 * passes; PHASE 12 may publish a release candidate; `1.0.0` only after the gate.
 */
final class Version
{
    public const CURRENT = '1.0.0-rc3';

    public static function current(): string
    {
        return self::CURRENT;
    }
}
