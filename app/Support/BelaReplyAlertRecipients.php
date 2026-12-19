<?php

namespace App\Support;

/**
 * Who receives "A Bela não respondeu": the comma-separated list in BELA_REPLY_ALERT_EMAILS.
 * Empty entries and invalid addresses are dropped; nothing configured means no email, only the bell.
 */
class BelaReplyAlertRecipients
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        $configured = config('services.bela.reply_alert_emails');

        if (! is_string($configured)) {
            return [];
        }

        $addresses = array_map(trim(...), explode(',', $configured));

        return array_values(array_filter(
            $addresses,
            fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false,
        ));
    }
}
