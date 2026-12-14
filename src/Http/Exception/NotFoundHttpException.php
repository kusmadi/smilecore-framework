<?php

declare(strict_types=1);

namespace SmileCore\Http\Exception;

final class NotFoundHttpException extends HttpException
{
    public function __construct(string $message = 'Halaman tidak ditemukan.')
    {
        parent::__construct(404, $message);
    }
}
