<?php

namespace App\Services\LaraTransfer;

use RuntimeException;
use Throwable;

/**
 * O LaraTransfer não respondeu a consulta (fora do ar, tempo esgotado, token recusado ou não configurado).
 */
class LaraTransferUnavailable extends RuntimeException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
