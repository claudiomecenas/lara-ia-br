<?php

namespace App\Actions\Contacts;

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use Illuminate\Support\Facades\DB;

class TrashContact
{
    /**
     * Send the contact to the trash. Refused while it has an open conversation; closed ones keep their history.
     */
    public function handle(Contact $contact): void
    {
        DB::transaction(function () use ($contact): void {
            $locked = Contact::query()->lockForUpdate()->findOrFail($contact->id);

            if (Conversation::query()->open()->where('contact_id', $locked->id)->exists()) {
                throw new ConversationActionNotAllowed('Feche a conversa antes de excluir o contato');
            }

            $locked->delete();
        });
    }
}
