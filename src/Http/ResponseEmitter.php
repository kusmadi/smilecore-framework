<?php

declare(strict_types=1);

namespace SmileCore\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * Writes a PSR-7 response to PHP's output. The only place in the framework that echoes.
 */
final class ResponseEmitter
{
    public function emit(ResponseInterface $response): void
    {
        if (!headers_sent()) {
            // Jangan bocorkan versi PHP lewat header bawaan SAPI (expose_php).
            header_remove('X-Powered-By');
            http_response_code($response->getStatusCode());

            foreach ($response->getHeaders() as $name => $values) {
                $replace = strtolower($name) !== 'set-cookie';

                foreach ($values as $value) {
                    header(sprintf('%s: %s', $name, $value), $replace);
                }
            }
        }

        $body = $response->getBody();

        if ($body->isSeekable()) {
            $body->rewind();
        }

        while (!$body->eof()) {
            echo $body->read(8192);
        }
    }
}
