<?php

declare(strict_types=1);

namespace SmileCore\Diagnostics;

enum DiagnosticStatus: string
{
    case Ok = 'OK';
    case Warn = 'WARN';
    case Fail = 'FAIL';
}
