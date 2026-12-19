<?php

namespace App\Actions\Contacts;

use App\Enums\ContactEmailAlert;
use App\Enums\ContactEmailSource;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\User;
use App\Support\ContactEmails;
use Illuminate\Support\Facades\DB;

class AddContactEmail
{
    use LocksContact;

    public function handle(Contact $contact, User $actor, string $email): ContactEmail
    {
        $email = ContactEmails::normalize($email);

        return DB::transaction(function () use ($contact, $actor, $email): ContactEmail {
            $locked = $this->lockContact($contact->id, $actor);

            if ($email === '' || mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new ContactActionNotAllowed('E-mail inválido.');
            }

            $row = ContactEmail::where('contact_id', $locked->id)->where('email', $email)->lockForUpdate()->first();

            if ($row !== null && $row->isActive()) {
                throw new ContactActionNotAllowed('Este e-mail já está no cadastro.');
            }

            if ($row === null) {
                $row = ContactEmail::create([
                    'contact_id' => $locked->id,
                    'email' => $email,
                    'source' => ContactEmailSource::Manual,
                ]);
            } else {
                // Restores a removed address, or confirms a suspected typo: the team typed it on purpose.
                $attributes = ['removed_at' => null, 'removed_by_user_id' => null, 'source' => ContactEmailSource::Manual];

                if ($row->alert === ContactEmailAlert::SuspectedTypo && $row->reviewed_at === null) {
                    $attributes['reviewed_at'] = now();
                    $attributes['reviewed_by_user_id'] = $actor->id;
                }

                $row->update($attributes);
            }

            ContactEmails::adopt($row);
            $this->notifyScreens($locked);

            return $row;
        });
    }
}
