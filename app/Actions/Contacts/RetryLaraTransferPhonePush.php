<?php

namespace App\Actions\Contacts;

use App\Models\Contact;
use App\Models\User;
use App\Support\ContactPhones;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * "Tentar de novo": sends the pending phone correction to LaraTransfer once more.
 */
class RetryLaraTransferPhonePush
{
    use LocksContact;

    public function handle(Contact $contact, User $actor): void
    {
        DB::transaction(function () use ($contact, $actor): void {
            Gate::forUser($actor)->authorize('merge', Contact::class);
            $locked = $this->lockContact($contact->id, $actor);

            if (! $locked->hasLaraTransferPhonePending()) {
                throw new ContactActionNotAllowed('Este contato não tem correção pendente no LaraTransfer.');
            }

            ContactPhones::queuePush($locked);
            $this->notifyScreens($locked);
        });
    }
}
