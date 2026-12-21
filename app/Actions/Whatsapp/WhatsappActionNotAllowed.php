<?php

namespace App\Actions\Whatsapp;

use RuntimeException;

/**
 * An operation on the WhatsApp of the company does not apply; the message (in Portuguese) is shown to the team.
 */
class WhatsappActionNotAllowed extends RuntimeException {}
