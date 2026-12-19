<?php

namespace App\Services\Whatsapp;

use RuntimeException;
use Throwable;

/**
 * A message did not go out, in one of three ways:
 * - `transient`: the request provably did not get through (could not connect, 5xx, 408, 429),
 *   so sending again is safe;
 * - `unconfirmed`: Meta may have accepted it, but no confirmation came back (the answer timed
 *   out or came without the message id). Meta has no idempotency key: sending again could put
 *   the same message twice in front of the customer, so a person decides;
 * - otherwise a refusal, with the code Meta gave (131047 = outside the 24h window).
 */
final class WhatsappSendFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $transient, public readonly ?int $metaCode = null, ?Throwable $previous = null, public readonly bool $unconfirmed = false)
    {
        parent::__construct($message, 0, $previous);
    }
}
