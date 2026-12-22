<?php

namespace App\Actions\Ai;

use RuntimeException;

/**
 * An operation on the configuration of the AI does not apply; the message (in Portuguese) is shown to the team,
 * next to the field at fault.
 */
class AiSettingsActionNotAllowed extends RuntimeException
{
    /**
     * @param  string  $field  the property of `AiConfiguration` at fault, or what else of the company is missing
     *                         (`TurnAiOn::WHATSAPP`, `TurnAiOn::AI_STAGE`)
     */
    public function __construct(string $message, public readonly string $field)
    {
        parent::__construct($message);
    }
}
