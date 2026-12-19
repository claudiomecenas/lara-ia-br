<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\ContactPhone;

/**
 * Possible duplicates of a contact seen by its phone: its primary registered among the other
 * numbers of another contact. The email alert (`other_contact`) lives in `contact_emails`; the
 * Chat panel adds it on its own.
 */
final class ContactDuplicates
{
    /**
     * @return list<array{reason: 'phone', text: string, contact_id: int}>
     */
    public static function byPhone(Contact $contact): array
    {
        if ($contact->is_simulation || $contact->trashed()) {
            return [];
        }

        $warnings = [];

        $registration = ContactPhone::ownerOf($contact->phone, $contact->id);

        if ($registration !== null) {
            $kind = mb_strtolower($registration->kind->label());
            $warnings[] = [
                'reason' => 'phone',
                'text' => "Este número está registrado como {$kind} de {$registration->contact->name}.",
                'contact_id' => $registration->contact_id,
            ];
        }

        return $warnings;
    }

    public static function existsByPhone(Contact $contact): bool
    {
        return self::byPhone($contact) !== [];
    }
}
