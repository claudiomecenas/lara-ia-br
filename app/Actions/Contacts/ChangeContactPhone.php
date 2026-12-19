<?php

namespace App\Actions\Contacts;

use App\Enums\ContactPhoneKind;
use App\Models\Contact;
use App\Models\User;
use App\Support\ContactPhones;
use Illuminate\Support\Facades\DB;

/**
 * Swaps the primary phone for a number no other contact has; the old one stays as `$oldKind`.
 * Open to whoever can edit the contact (the Contacts form saves a changed phone through here).
 */
class ChangeContactPhone
{
    use LocksContact;

    public function handle(Contact $contact, string $newPhone, ContactPhoneKind $oldKind, User $actor): void
    {
        DB::transaction(function () use ($contact, $newPhone, $oldKind, $actor): void {
            $locked = $this->lockContact($contact->id, $actor);

            $phone = ContactPhones::ensureAvailable($locked, $newPhone);

            ContactPhones::changePrimary($locked, $phone, $oldKind, $actor);
            $this->notifyScreens($locked);
        });
    }
}
