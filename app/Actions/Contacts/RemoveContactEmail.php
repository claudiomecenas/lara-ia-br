<?php

namespace App\Actions\Contacts;

use App\Models\ContactEmail;
use App\Models\User;
use App\Support\ContactEmails;
use Illuminate\Support\Facades\DB;

class RemoveContactEmail
{
    use LocksContact;

    public function handle(ContactEmail $email, User $actor): void
    {
        DB::transaction(function () use ($email, $actor): void {
            $contact = $this->lockContact($email->contact_id, $actor);
            $row = ContactEmail::query()->lockForUpdate()->findOrFail($email->id);

            if ($row->removed_at !== null) {
                throw new ContactActionNotAllowed('Este e-mail já foi removido.');
            }

            $row->update(['removed_at' => now(), 'removed_by_user_id' => $actor->id]);

            if ($contact->email !== null && ContactEmails::normalize($contact->email) === $row->email) {
                ContactEmails::promote($contact);
            }

            $this->notifyScreens($contact);
        });
    }
}
