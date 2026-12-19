<?php

namespace App\Actions\Contacts;

use App\Models\ContactEmail;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MakeContactEmailPrimary
{
    use LocksContact;

    public function handle(ContactEmail $email, User $actor): void
    {
        DB::transaction(function () use ($email, $actor): void {
            $contact = $this->lockContact($email->contact_id, $actor);
            $row = ContactEmail::query()->lockForUpdate()->findOrFail($email->id);

            if (! $row->isActive()) {
                throw new ContactActionNotAllowed('Só um e-mail ativo pode ser o principal.');
            }

            if ($contact->email !== $row->email) {
                // Quietly: the update hook would read the change as an edit and remove the old primary.
                $contact->email = $row->email;
                $contact->saveQuietly();
            }

            $this->notifyScreens($contact);
        });
    }
}
