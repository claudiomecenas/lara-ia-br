<?php

namespace App\Actions\Contacts;

use RuntimeException;

/**
 * An operation on a contact does not apply; the message (in Portuguese) is shown to the team.
 */
class ContactActionNotAllowed extends RuntimeException {}
