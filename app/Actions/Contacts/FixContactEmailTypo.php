<?php

namespace App\Actions\Contacts;

use App\Enums\ContactEmailAlert;
use App\Models\ContactEmail;
use App\Models\User;
use App\Support\EmailExtractor;
use Illuminate\Support\Facades\DB;

/**
 * Swaps a suspected typo for the address it most likely meant: the wrong one is removed and the suggestion
 * is added (or restored) with the same rules as a typed address. Returns the row of the right address.
 */
class FixContactEmailTypo
{
    use LocksContact;

    public function __construct(
        private readonly RemoveContactEmail $remove,
        private readonly AddContactEmail $add,
    ) {}

    public function handle(ContactEmail $email, User $actor): ContactEmail
    {
        return DB::transaction(function () use ($email, $actor): ContactEmail {
            $contact = $this->lockContact($email->contact_id, $actor);
            $row = ContactEmail::query()->lockForUpdate()->findOrFail($email->id);

            if ($row->alert !== ContactEmailAlert::SuspectedTypo || $row->reviewed_at !== null || $row->removed_at !== null) {
                throw new ContactActionNotAllowed('Este e-mail não tem aviso de erro de digitação.');
            }

            $suggestion = EmailExtractor::suspectedTypo($row->email);

            if ($suggestion === null) {
                throw new ContactActionNotAllowed('Não há correção sugerida para este e-mail.');
            }

            $this->remove->handle($row, $actor);

            $existing = ContactEmail::active()->where('contact_id', $contact->id)->where('email', $suggestion)->first();

            return $existing ?? $this->add->handle($contact, $actor, $suggestion);
        });
    }
}
