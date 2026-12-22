<?php

namespace App\Support;

use App\Support\Ai\AiSettings;

/**
 * Who receives "A IA não respondeu": the comma-separated list in the configuration of the company.
 * Empty entries and invalid addresses are dropped; nothing configured means no email, only the bell.
 */
class AiReplyAlertRecipients
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        $addresses = array_map(trim(...), explode(',', AiSettings::current()->replyAlertEmails));

        return array_values(array_filter(
            $addresses,
            fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false,
        ));
    }
}
