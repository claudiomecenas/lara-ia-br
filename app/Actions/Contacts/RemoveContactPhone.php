<?php

namespace App\Actions\Contacts;

use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Takes another or an old number out of the contact. Nothing changes at LaraTransfer.
 */
class RemoveContactPhone
{
    use LocksContact;

    public function handle(ContactPhone $phone, User $actor): void
    {
        DB::transaction(function () use ($phone, $actor): void {
            Gate::forUser($actor)->authorize('merge', Contact::class);
            $locked = $this->lockContact($phone->contact_id, $actor);

            if ($locked->hasLaraTransferPhonePending()) {
                throw new ContactActionNotAllowed('Há uma correção pendente no LaraTransfer. Resolva antes de remover o número.');
            }

            ContactPhone::query()->whereKey($phone->id)->where('contact_id', $locked->id)->delete();

            $this->notifyScreens($locked);
        });
    }
}
