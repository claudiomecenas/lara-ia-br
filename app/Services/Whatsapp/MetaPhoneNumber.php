<?php

namespace App\Services\Whatsapp;

/**
 * A number of the WhatsApp account, as Meta lists it: its id at Meta and the phone as Meta shows it.
 */
final readonly class MetaPhoneNumber
{
    public function __construct(
        public string $id,
        public string $displayPhoneNumber,
    ) {}
}
