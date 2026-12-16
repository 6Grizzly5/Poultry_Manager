<?php
namespace App\Exceptions;

use RuntimeException;
use Throwable;

/** Un service interne (Django crypto / ML) ne répond pas ou refuse l'appel : l'API répond 503 avec un message clair. */
class ServiceUnavailableException extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason = 'service_unavailable', ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
