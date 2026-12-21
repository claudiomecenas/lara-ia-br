<?php

namespace App\Support;

use App\Enums\WhatsappAccountFailure;

/**
 * What "Testar conexão" found, ready for the screen: whether it worked, one message in Portuguese, the numbers
 * of the account when it worked, the reason when Meta refused or failed, and the fields still to fill in when
 * Meta was not called. No model and no token.
 */
final readonly class WhatsappConnectionReport
{
    /**
     * @param  list<array{phone: string, id: string}>  $numbers
     * @param  list<string>  $missing  names of the missing fields, as the settings screen shows them
     */
    public function __construct(
        public bool $successful,
        public string $message,
        public array $numbers = [],
        public ?WhatsappAccountFailure $failure = null,
        public array $missing = [],
    ) {}
}
