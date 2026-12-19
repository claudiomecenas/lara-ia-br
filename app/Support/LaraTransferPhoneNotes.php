<?php

namespace App\Support;

use App\Models\Contact;

/**
 * The observation lines sent to LaraTransfer with a corrected phone: the five most recent
 * non-primary numbers of the contact.
 */
final class LaraTransferPhoneNotes
{
    public const int LIMIT = 5;

    /**
     * @return list<string>
     */
    public static function for(Contact $contact): array
    {
        $notes = [];

        foreach ($contact->phones()->limit(self::LIMIT)->get() as $row) {
            $notes[] = sprintf(
                '%s: %s (Lara Atende, %s)',
                $row->kind->label(),
                PhoneNormalizer::format($row->phone) ?? $row->phone,
                LocalTime::format($row->created_at, 'd/m/Y'),
            );
        }

        return $notes;
    }
}
