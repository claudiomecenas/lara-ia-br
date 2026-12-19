<?php

namespace App\Actions\Contacts;

use App\Actions\Atendimento\RecordConversationEvent;
use App\Enums\ContactEmailAlert;
use App\Enums\ContactPhoneKind;
use App\Enums\MarketingConsent;
use App\Enums\MessageType;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\ContactMerge;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Support\ContactEmails;
use App\Support\ContactPhones;
use App\Support\PhoneNormalizer;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Two contacts become one: the LaraTransfer client stays (or else the oldest) and takes the
 * history, the numbers and the email addresses of the other, which is deleted for good with a
 * snapshot in `contact_merges`. The primary phone is one of the two primaries; the other one is
 * kept as `$otherKind`. Returns the contact that stayed.
 */
class MergeContacts
{
    use LocksContact;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    public function handle(Contact $a, Contact $b, string $primaryPhone, ContactPhoneKind $otherKind, User $actor): Contact
    {
        $primary = PhoneNormalizer::key($primaryPhone);

        /** @var array{Contact, list<int>} $result */
        $result = DB::transaction(function () use ($a, $b, $primary, $otherKind, $actor): array {
            Gate::forUser($actor)->authorize('merge', Contact::class);

            if ($a->id === $b->id) {
                throw new ContactActionNotAllowed('Escolha dois contatos diferentes.');
            }

            [$first, $second] = $this->lock($a->id, $b->id, $actor);
            $primary = $this->refuse($first, $second, $primary);

            [$kept, $absorbed] = $first->laratransfer_client_id !== null || $second->laratransfer_client_id === null
                ? [$first, $second]
                : [$second, $first];

            return $this->merge($kept, $absorbed, $primary, $otherKind, $actor);
        });

        [$kept, $movedIds] = $result;

        // The mass update skipped the observer: every moved conversation is told by hand.
        foreach ($movedIds as $id) {
            Realtime::conversationChanged($id);
        }

        return $kept->refresh();
    }

    /**
     * The lock order of the message entry (`ReceiveWhatsappMessage`): the advisory lock of each
     * primary phone, in alphabetical order, then the rows, by id.
     *
     * @return array{Contact, Contact}
     */
    private function lock(int $a, int $b, User $actor): array
    {
        $phones = Contact::withTrashed()->whereKey([$a, $b])->pluck('phone')->all();
        sort($phones, SORT_STRING);

        foreach ($phones as $phone) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [$phone]);
        }

        return [$this->lockContact(min($a, $b), $actor), $this->lockContact(max($a, $b), $actor)];
    }

    private function refuse(Contact $first, Contact $second, ?string $primary): string
    {
        if ($first->laratransfer_client_id !== null && $second->laratransfer_client_id !== null) {
            throw new ContactActionNotAllowed('Os dois contatos são clientes no LaraTransfer. Una os cadastros lá primeiro.');
        }

        $withOpen = Conversation::query()->open()->whereIn('contact_id', [$first->id, $second->id])->distinct()->count('contact_id');

        if ($withOpen > 1) {
            throw new ContactActionNotAllowed('Os dois contatos têm conversa aberta. Feche uma delas antes de unir.');
        }

        if ($primary === null || ! in_array($primary, [$first->phone, $second->phone], true)) {
            throw new ContactActionNotAllowed('Escolha como principal o número de um dos dois contatos.');
        }

        return $primary;
    }

    /**
     * @return array{Contact, list<int>} the contact that stayed and the ids of the moved conversations
     */
    private function merge(Contact $kept, Contact $absorbed, string $primary, ContactPhoneKind $otherKind, User $actor): array
    {
        $owner = $kept->phone === $primary ? $kept : $absorbed;
        $other = $owner->is($kept) ? $absorbed : $kept;
        $otherPhone = $other->phone;

        $snapshot = $this->snapshot($absorbed);
        $openOnOther = Conversation::query()->open()->where('contact_id', $other->id)->exists();
        $recentOnOther = $this->wroteInTheLastDay($other);

        // Legacy and simulation scopes included: nothing of the absorbed contact goes in the cascade.
        $movedIds = array_values(Conversation::query()->withoutGlobalScopes()->where('contact_id', $absorbed->id)
            ->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        Conversation::query()->withoutGlobalScopes()->whereKey($movedIds)->update(['contact_id' => $kept->id]);

        $shared = ContactEmails::absorb($absorbed, $kept);
        $movedFrom = $this->movePhones($kept, $absorbed, $primary, $otherPhone, $otherKind, $actor);
        ContactMerge::query()->where('contact_id', $absorbed->id)->update(['contact_id' => $kept->id]);

        $this->fillProfile($kept, $absorbed, $primary);
        $waId = $owner->wa_id;
        $cutoffs = array_filter([$kept->inbound_cutoff_at, $absorbed->inbound_cutoff_at, $recentOnOther ? now()->toImmutable() : null]);
        $cutoff = $cutoffs === [] ? null : max($cutoffs);

        // contacts.phone and jetsales_id are unique: the absorbed contact leaves before its values move.
        $absorbed->forceDelete();

        $kept->phone = $primary; // the mutator recalculates the UF, unless uf_is_manual
        $kept->forceFill([
            'wa_id' => $waId,
            'inbound_cutoff_at' => $cutoff,
            'laratransfer_phone_conflict_contact_id' => null,
        ])->save();

        if ($kept->email === null) {
            ContactEmails::promote($kept);
        }

        Contact::withTrashed()->where('laratransfer_phone_conflict_contact_id', $kept->id)
            ->update(['laratransfer_phone_conflict_contact_id' => null]);

        $this->reviewPairAlerts($kept, $shared, $actor);

        ContactMerge::create([
            'contact_id' => $kept->id,
            'absorbed' => [...$snapshot, 'conversation_ids' => $movedIds, 'moved_phone_from_contact_id' => $movedFrom],
            'primary_phone' => $primary,
            'user_id' => $actor->id,
        ]);

        $this->recordOnOpenConversation($kept, $actor, $primary, $otherPhone, $openOnOther);

        ContactPhones::queuePush($kept);
        $this->notifyScreens($kept);

        return [$kept, $movedIds];
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Contact $absorbed): array
    {
        return [
            'id' => $absorbed->id,
            'name' => $absorbed->name,
            'phone' => $absorbed->phone,
            'source' => $absorbed->source->value,
            'jetsales_id' => $absorbed->jetsales_id,
            'laratransfer_client_id' => $absorbed->laratransfer_client_id,
            'emails' => ContactEmail::query()->where('contact_id', $absorbed->id)->orderBy('id')->get()
                ->map(fn (ContactEmail $email): array => [
                    'email' => $email->email,
                    'source' => $email->source->value,
                    'removed' => $email->removed_at !== null,
                ])->all(),
            'created_at' => $absorbed->created_at?->toIso8601String(),
        ];
    }

    private function wroteInTheLastDay(Contact $contact): bool
    {
        return Message::query()
            ->where('type', MessageType::Inbound)
            ->where('created_at', '>=', now()->subHours(Conversation::WHATSAPP_WINDOW_HOURS))
            ->whereIn('conversation_id', Conversation::query()->withoutGlobalScopes()->select('id')->where('contact_id', $contact->id))
            ->exists();
    }

    /**
     * The absorbed numbers come along; the primary leaves the lists of the pair; the number that
     * stops being primary is registered on the kept contact, taken from a third contact if one had it.
     *
     * @return int|null the third contact that lost the number
     */
    private function movePhones(Contact $kept, Contact $absorbed, string $primary, string $otherPhone, ContactPhoneKind $otherKind, User $actor): ?int
    {
        $pair = [$kept->id, $absorbed->id];
        $movedFrom = ContactPhone::query()->where('phone', $otherPhone)->whereNotIn('contact_id', $pair)->value('contact_id');

        ContactPhone::query()
            ->where('phone', $otherPhone)
            ->orWhere(fn ($query) => $query->where('phone', $primary)->whereIn('contact_id', $pair))
            ->delete();
        ContactPhone::query()->where('contact_id', $absorbed->id)->update(['contact_id' => $kept->id]);

        ContactPhone::create([
            'contact_id' => $kept->id,
            'phone' => $otherPhone,
            'kind' => $otherKind,
            'created_by_user_id' => $actor->id,
        ]);

        return $movedFrom === null ? null : (int) $movedFrom;
    }

    /**
     * The kept contact's data win; the absorbed one only fills what is empty. A refusal of offers
     * by either one stays.
     */
    private function fillProfile(Contact $kept, Contact $absorbed, string $primary): void
    {
        if ($kept->hasPlaceholderName()) {
            $kept->name = $absorbed->hasPlaceholderName() ? (PhoneNormalizer::format($primary) ?? $primary) : $absorbed->name;
        }

        $kept->city ??= $absorbed->city;
        $kept->person_type ??= $absorbed->person_type;
        $kept->birthday ??= $absorbed->birthday;
        $kept->jetsales_id ??= $absorbed->jetsales_id;

        if ($kept->jetsales_data !== null || $absorbed->jetsales_data !== null) {
            $kept->jetsales_data = [...$kept->jetsales_data ?? [], ...$absorbed->jetsales_data ?? []];
        }

        if ($absorbed->marketing_consent === MarketingConsent::Refused && $kept->marketing_consent !== MarketingConsent::Refused) {
            $kept->marketing_consent = MarketingConsent::Refused;
            $kept->marketing_consent_at = $absorbed->marketing_consent_at;
        }

        if ($kept->email === null && $absorbed->email !== null
            && ContactEmail::query()->active()->where('contact_id', $kept->id)->where('email', $absorbed->email)->exists()) {
            $kept->email = $absorbed->email;
        }
    }

    /**
     * An `other_contact` alert raised because the address was on the other contact of the pair is
     * reviewed, as `ReviewContactEmailAlert` does; an address still on a third contact keeps its alert.
     *
     * @param  list<string>  $shared
     */
    private function reviewPairAlerts(Contact $kept, array $shared, User $actor): void
    {
        $rows = ContactEmail::query()->pendingAlert()
            ->where('contact_id', $kept->id)
            ->where('alert', ContactEmailAlert::OtherContact)
            ->whereIn('email', $shared)
            ->get();

        foreach ($rows as $row) {
            $elsewhere = ContactEmail::query()->where('email', $row->email)->where('contact_id', '!=', $kept->id)->whereNull('removed_at')->exists();

            if (! $elsewhere) {
                $row->update(['reviewed_at' => now(), 'reviewed_by_user_id' => $actor->id]);
                ContactEmails::adopt($row);
            }
        }
    }

    private function recordOnOpenConversation(Contact $kept, User $actor, string $primary, string $otherPhone, bool $openOnOther): void
    {
        $conversations = Conversation::query()->open()->where('contact_id', $kept->id)->lockForUpdate()->get();

        foreach ($conversations as $conversation) {
            // Messages of the other number do not open the window of the primary one at Meta.
            if ($openOnOther) {
                $conversation->forceFill(['last_inbound_at' => null])->save();
                $formatted = PhoneNormalizer::format($primary) ?? $primary;
                $this->recordEvent->handle(
                    $conversation,
                    "Telefone do contato trocado para {$formatted}. A janela de 24 h recomeça quando o cliente escrever pelo número novo.",
                );
            }

            // The number of the other contact, as seen from the conversation that gets the event.
            $joined = $openOnOther ? $primary : $otherPhone;
            $this->recordEvent->handle(
                $conversation,
                "{$actor->name} uniu este contato ao cadastro de ".(PhoneNormalizer::format($joined) ?? $joined),
            );
        }
    }
}
