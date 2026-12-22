<?php

namespace App\Exceptions\Atendimento;

use DomainException;

/**
 * Thrown when the AI answers a message the lead has already followed with a newer one: nothing is recorded, and the
 * call made for the newest message answers everything.
 */
class StaleAiReply extends DomainException
{
    /** What tells this 409 of the API from the one of a conversation that is not with the AI. */
    public const string REASON = 'stale_reply';

    public function __construct()
    {
        parent::__construct('O lead já mandou uma mensagem mais nova');
    }
}
