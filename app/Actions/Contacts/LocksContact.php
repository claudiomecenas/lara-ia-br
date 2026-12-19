<?php

namespace App\Actions\Contacts;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\User;
use App\Support\Realtime;
use Illuminate\Support\Facades\Gate;

/**
 * Shared steps of the contact Actions: authorize, lock the row, refuse simulations and trashed contacts,
 * and tell the screens afterwards. Call these inside the Action's own `DB::transaction`.
 */
trait LocksContact
{
    private function lockContact(int $contactId, User $actor): Contact
    {
        $contact = Contact::withTrashed()->lockForUpdate()->find($contactId);

        if ($contact === null) {
            throw new ContactActionNotAllowed('Contato não encontrado.');
        }

        Gate::forUser($actor)->authorize('update', $contact);

        if ($contact->trashed()) {
            throw new ContactActionNotAllowed('Contato na lixeira: restaure antes de editar.');
        }

        if ($contact->is_simulation) {
            throw new ContactActionNotAllowed('Contato de simulação não tem cadastro.');
        }

        return $contact;
    }

    private function notifyScreens(Contact $contact): void
    {
        $conversationId = Conversation::query()
            ->where('contact_id', $contact->id)
            ->latest('id')
            ->value('id');

        if ($conversationId !== null) {
            Realtime::conversationChanged((int) $conversationId);
        }
    }
}
