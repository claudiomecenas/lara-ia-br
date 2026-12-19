<?php

namespace App\Services\N8n;

use RuntimeException;
use Throwable;

/**
 * O n8n não aceitou o disparo (fora do ar, tempo esgotado, segredo recusado ou não configurado).
 */
class N8nUnavailable extends RuntimeException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
