<?php

namespace App\Support;

use App\Actions\Atendimento\RecordConversationEvent;
use App\Actions\Contacts\ContactActionNotAllowed;
use App\Enums\ContactPhoneKind;
use App\Jobs\PushContactPhoneToLaraTransfer;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Models\User;

/**
 * The phone steps shared by the contact Actions and the LaraTransfer sync. No authorization, no
 * screen notice: call them inside the caller's transaction, with the contact already locked.
 */
class ContactPhones
{
    /**
     * Makes `$newPhone` (already canonical) the primary phone. The old primary is kept as `$oldKind`;
     * the new number leaves the other numbers of whoever had it. The new number never wrote here, so
     * `wa_id` is cleared and the 24 h window starts over on it.
     */
    public static function changePrimary(Contact $contact, string $newPhone, ContactPhoneKind $oldKind, ?User $actor): void
    {
        $oldPhone = $contact->phone;

        // contact_phones.phone is unique: the new primary leaves the list, and the old one, if a third
        // contact had it registered, moves to this contact (having been its primary weighs more).
        ContactPhone::query()->whereIn('phone', [$newPhone, $oldPhone])->delete();

        ContactPhone::create([
            'contact_id' => $contact->id,
            'phone' => $oldPhone,
            'kind' => $oldKind,
            'created_by_user_id' => $actor?->id,
        ]);

        // The phone mutator recalculates the UF, unless the team chose it (uf_is_manual).
        $contact->phone = $newPhone;
        $contact->forceFill(['wa_id' => null, 'inbound_cutoff_at' => now()])->save();

        $formatted = PhoneNormalizer::format($newPhone) ?? $newPhone;
        $conversations = Conversation::query()->where('contact_id', $contact->id)->open()->lockForUpdate()->get();

        foreach ($conversations as $conversation) {
            $conversation->forceFill(['last_inbound_at' => null])->save();
            app(RecordConversationEvent::class)->handle(
                $conversation,
                "Telefone do contato trocado para {$formatted}. A janela de 24 h recomeça quando o cliente escrever pelo número novo.",
            );
        }
    }

    /**
     * The canonical form of a phone the team wants on this contact, refused when it is invalid or
     * already belongs to this or another contact.
     */
    public static function ensureAvailable(Contact $contact, string $raw): string
    {
        $phone = PhoneNormalizer::key($raw) ?? throw new ContactActionNotAllowed('Telefone inválido.');

        if ($phone === $contact->phone || $contact->phones()->where('phone', $phone)->exists()) {
            throw new ContactActionNotAllowed('Este número já está no cadastro.');
        }

        // contacts.phone is unique trash included: simulations and trashed contacts hold numbers too.
        $holder = Contact::withTrashed()->where('phone', $phone)->whereKeyNot($contact->id)->first();

        if ($holder?->is_simulation) {
            throw new ContactActionNotAllowed('Este número é de uma simulação.');
        }

        if ($holder?->trashed()) {
            throw new ContactActionNotAllowed('Este número é de um contato na lixeira. Restaure-o e una os dois contatos.');
        }

        if ($holder !== null) {
            throw new ContactActionNotAllowed('Este número já é de outro contato. Una os dois contatos.');
        }

        $registered = ContactPhone::ownerOf($phone, $contact->id);

        if ($registered !== null) {
            throw new ContactActionNotAllowed("Este número está registrado no cadastro de {$registered->contact->name}. Una os dois contatos.");
        }

        return $phone;
    }

    /**
     * For a LaraTransfer client, opens the pending correction and sends it after the commit.
     */
    public static function queuePush(Contact $contact): void
    {
        if ($contact->laratransfer_client_id === null) {
            return;
        }

        $contact->forceFill(['laratransfer_phone_pending_at' => now(), 'laratransfer_phone_issue' => null])->save();

        PushContactPhoneToLaraTransfer::dispatch($contact->id)->afterCommit();
    }
}
