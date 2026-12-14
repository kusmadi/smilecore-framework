<?php

declare(strict_types=1);

namespace SmileCore\Http\Exception;

final class MethodNotAllowedHttpException extends HttpException
{
    /**
     * @param list<string> $allowedMethods
     */
    public function __construct(array $allowedMethods)
    {
        $allow = implode(', ', array_values(array_unique($allowedMethods)));

        parent::__construct(
            405,
            sprintf('Metode HTTP tidak diizinkan untuk rute ini. Metode yang diizinkan: %s.', $allow),
            ['Allow' => $allow],
        );
    }
}
