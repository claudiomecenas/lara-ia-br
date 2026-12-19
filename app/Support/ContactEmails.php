<?php

namespace App\Support;

use App\Enums\ContactEmailAlert;
use App\Enums\ContactEmailSource;
use App\Enums\ContactSource;
use App\Models\Contact;
use App\Models\ContactEmail;

/**
 * Keeps `contacts.email` (the primary address) in step with the `contact_emails` list.
 * Every method runs inside the transaction of whoever saves the contact.
 */
class ContactEmails
{
    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Called by the contact `created` and `updated` hooks (inside the save transaction): reflects
     * `contacts.email` in the list. `wasRecentlyCreated` stays true on the instance after later saves,
     * so the caller says whether this is the insert.
     */
    public static function syncPrimary(Contact $contact, bool $created = false): void
    {
        if (! $created && ! $contact->wasChanged('email')) {
            return;
        }

        $new = self::clean($contact->email);
        $old = $created ? null : self::clean($contact->getPrevious()['email'] ?? null);

        if ($new !== null) {
            $row = ContactEmail::where('contact_id', $contact->id)->where('email', $new)->first();

            if ($row === null) {
                ContactEmail::create([
                    'contact_id' => $contact->id,
                    'email' => $new,
                    'source' => $created ? match ($contact->source) {
                        ContactSource::JetSales => ContactEmailSource::JetSales,
                        ContactSource::LaraTransfer => ContactEmailSource::LaraTransfer,
                        default => ContactEmailSource::Manual,
                    } : ContactEmailSource::Manual,
                ]);
            } elseif ($row->removed_at !== null || ($row->alert === ContactEmailAlert::SuspectedTypo && $row->reviewed_at === null)) {
                // Restores a removed address; typing a suspected typo by hand is the team confirming it
                // (nobody is known here, so the reviewer stays empty).
                $attributes = ['removed_at' => null, 'removed_by_user_id' => null];

                if ($row->alert === ContactEmailAlert::SuspectedTypo && $row->reviewed_at === null) {
                    $attributes['reviewed_at'] = now();
                }

                $row->update($attributes);
            }
        }

        if ($old !== null && $old !== $new) {
            ContactEmail::where('contact_id', $contact->id)
                ->where('email', $old)
                ->whereNull('removed_at')
                ->update(['removed_at' => now()]);
        }

        if ($new === null && $old !== null) {
            self::promote($contact);
        }
    }

    /**
     * Writes the oldest active address (or null) into `contacts.email`, without running the hook again.
     */
    public static function promote(Contact $contact): void
    {
        $email = ContactEmail::active()
            ->where('contact_id', $contact->id)
            ->orderBy('id')
            ->value('email');

        if (self::clean($contact->email) === $email) {
            return;
        }

        $contact->email = $email;
        $contact->saveQuietly();
    }

    /**
     * An active address becomes the primary one when the contact has none.
     */
    public static function adopt(ContactEmail $email): void
    {
        if (! $email->isActive()) {
            return;
        }

        $contact = Contact::withTrashed()->find($email->contact_id);

        if ($contact === null || self::clean($contact->email) !== null) {
            return;
        }

        $contact->email = $email->email;
        $contact->saveQuietly();
    }

    /**
     * Moves the address rows of `$from` to `$to` (a merge). A repeated address keeps one row: the
     * active one wins over the removed one, and the row of `$to` wins a tie. Rows only: the
     * primary address of `$to` is the caller's.
     *
     * @return list<string> the addresses both contacts had
     */
    public static function absorb(Contact $from, Contact $to): array
    {
        $kept = ContactEmail::query()->where('contact_id', $to->id)->get()->keyBy('email');
        $shared = [];

        foreach (ContactEmail::query()->where('contact_id', $from->id)->orderBy('id')->get() as $row) {
            $mine = $kept->get($row->email);

            if ($mine !== null) {
                $shared[] = $row->email;

                if ($mine->removed_at === null || $row->removed_at !== null) {
                    $row->delete();

                    continue;
                }

                // (contact_id, email) is unique: the losing row goes first.
                $mine->delete();
            }

            $row->update(['contact_id' => $to->id]);
        }

        return $shared;
    }

    private static function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = self::normalize($value);

        return $value === '' ? null : $value;
    }
}
