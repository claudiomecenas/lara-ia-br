<?php

namespace App\Services\Whatsapp;

use App\Enums\WhatsappAccountFailure;
use RuntimeException;

/**
 * A read of the WhatsApp account did not work. `reason` says why; `metaMessage` is the text Meta gave, when it
 * gave one, already without the token. No previous exception rides along, so no text with the token escapes.
 */
final class WhatsappAccountUnavailable extends RuntimeException
{
    public function __construct(public readonly WhatsappAccountFailure $reason, public readonly ?string $metaMessage = null)
    {
        parent::__construct($metaMessage === null ? $reason->message() : $reason->message().' Resposta da Meta: '.$metaMessage);
    }
}
