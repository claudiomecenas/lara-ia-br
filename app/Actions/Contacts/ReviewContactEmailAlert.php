<?php

namespace App\Actions\Contacts;

use App\Models\ContactEmail;
use App\Models\User;
use App\Support\ContactEmails;
use Illuminate\Support\Facades\DB;

class ReviewContactEmailAlert
{
    use LocksContact;

    public function handle(ContactEmail $email, User $actor): void
    {
        DB::transaction(function () use ($email, $actor): void {
            $contact = $this->lockContact($email->contact_id, $actor);
            $row = ContactEmail::query()->lockForUpdate()->findOrFail($email->id);

            if ($row->alert === null || $row->reviewed_at !== null || $row->removed_at !== null) {
                throw new ContactActionNotAllowed('Este e-mail não tem aviso pendente.');
            }

            $row->update(['reviewed_at' => now(), 'reviewed_by_user_id' => $actor->id]);

            ContactEmails::adopt($row);
            $this->notifyScreens($contact);
        });
    }
}
