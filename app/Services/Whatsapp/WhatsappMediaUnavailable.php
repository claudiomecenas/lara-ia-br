<?php

namespace App\Services\Whatsapp;

use RuntimeException;
use Throwable;

/**
 * Meta refused or failed to deliver a media file. `permanent` marks failures that retrying
 * will not fix (expired media, file too big, 4xx other than 408 and 429).
 */
class WhatsappMediaUnavailable extends RuntimeException
{
    public const string TOO_BIG = 'Arquivo grande demais';

    public function __construct(string $message, public readonly bool $permanent = false, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
