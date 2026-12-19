<?php

namespace App\Actions\Contacts;

use App\Enums\ContactPhoneKind;
use App\Models\Contact;
use App\Models\User;
use App\Support\ContactPhones;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Swaps the primary phone for a number no other contact has; the old one stays as `$oldKind` and,
 * for a LaraTransfer client, the correction is sent there. The only way to change a client's phone.
 */
class ChangeContactPhone
{
    use LocksContact;

    public function handle(Contact $contact, string $newPhone, ContactPhoneKind $oldKind, User $actor): void
    {
        DB::transaction(function () use ($contact, $newPhone, $oldKind, $actor): void {
            Gate::forUser($actor)->authorize('merge', Contact::class);
            $locked = $this->lockContact($contact->id, $actor);

            $phone = ContactPhones::ensureAvailable($locked, $newPhone);

            ContactPhones::changePrimary($locked, $phone, $oldKind, $actor);
            ContactPhones::queuePush($locked);
            $this->notifyScreens($locked);
        });
    }
}
