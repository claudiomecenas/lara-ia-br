<?php

namespace App\Exceptions\Atendimento;

use DomainException;

/**
 * Thrown when an attendance operation does not apply to the conversation's current state.
 */
class ConversationActionNotAllowed extends DomainException {}
