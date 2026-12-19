<?php

namespace App\Actions\Contacts;

use App\Enums\ContactPhoneKind;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\User;
use App\Support\ContactPhones;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Registers another or an old number of the contact, without a merge; a LaraTransfer client gets
 * the observation line there.
 */
class AddContactPhone
{
    use LocksContact;

    public function handle(Contact $contact, string $phone, ContactPhoneKind $kind, User $actor): ContactPhone
    {
        return DB::transaction(function () use ($contact, $phone, $kind, $actor): ContactPhone {
            Gate::forUser($actor)->authorize('merge', Contact::class);
            $locked = $this->lockContact($contact->id, $actor);

            $canonical = ContactPhones::ensureAvailable($locked, $phone);

            // A row of a trashed or simulation contact would block the unique phone: the live contact wins.
            ContactPhone::query()->where('phone', $canonical)->delete();

            $row = ContactPhone::create([
                'contact_id' => $locked->id,
                'phone' => $canonical,
                'kind' => $kind,
                'created_by_user_id' => $actor->id,
            ]);

            ContactPhones::queuePush($locked);
            $this->notifyScreens($locked);

            return $row;
        });
    }
}
