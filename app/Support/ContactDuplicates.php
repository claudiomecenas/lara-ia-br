<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\ContactPhone;

/**
 * Possible duplicates of a contact seen by its phone: its primary registered among the other
 * numbers of another contact, and the conflict the LaraTransfer sync found (seen from both
 * contacts). The email alert lives in `contact_emails`; the Chat panel adds it on its own.
 */
final class ContactDuplicates
{
    /**
     * @return list<array{reason: 'phone'|'laratransfer', text: string, contact_id: int}>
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

        if ($contact->laratransfer_phone_conflict_contact_id !== null) {
            $holderOfNumber = Contact::query()->real()->find($contact->laratransfer_phone_conflict_contact_id);

            if ($holderOfNumber !== null) {
                $warnings[] = [
                    'reason' => 'laratransfer',
                    'text' => "O LaraTransfer trocou o telefone deste cliente para o número de {$holderOfNumber->name}.",
                    'contact_id' => $holderOfNumber->id,
                ];
            }
        }

        Contact::query()
            ->real()
            ->where('laratransfer_phone_conflict_contact_id', $contact->id)
            ->orderBy('id')
            ->get(['id', 'name'])
            ->each(function (Contact $client) use (&$warnings): void {
                $warnings[] = [
                    'reason' => 'laratransfer',
                    'text' => "O LaraTransfer registra este número como o do cliente {$client->name}.",
                    'contact_id' => $client->id,
                ];
            });

        return $warnings;
    }

    public static function existsByPhone(Contact $contact): bool
    {
        return self::byPhone($contact) !== [];
    }
}
