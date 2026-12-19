<?php

namespace App\Actions\Contacts;

use App\Enums\ContactEmailAlert;
use App\Enums\ContactEmailSource;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\ContactEmails;
use App\Support\EmailExtractor;
use App\Support\HarvestResult;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads what the client wrote in a conversation and keeps the addresses found in the contact's list.
 * Suspected typos and addresses of another contact raise an alert (one internal note per run).
 * Never throws: a failed harvest must not break a transfer. The conversation may be legacy.
 */
class HarvestEmailsFromConversation
{
    public const string ALERT_HEADER = '⚠ E-mail a conferir:';

    public const string OTHER_CONTACT_ADVICE = 'Pergunte ao cliente se ele trocou de número ou usa os dois. Se for a mesma pessoa, avise a gerência para unir os contatos.';

    public function handle(Conversation $conversation, bool $alerts = true): HarvestResult
    {
        try {
            $noted = false;
            $result = DB::transaction(function () use ($conversation, $alerts, &$noted): HarvestResult {
                return $this->harvest($conversation, $alerts, $noted);
            });

            if ($noted) {
                Realtime::conversationChanged($conversation->id);
            }

            return $result;
        } catch (Throwable $e) {
            report($e);

            return new HarvestResult;
        }
    }

    private function harvest(Conversation $conversation, bool $alerts, bool &$noted): HarvestResult
    {
        $contact = Contact::query()->lockForUpdate()->find($conversation->contact_id);

        if ($contact === null || $contact->is_simulation) {
            return new HarvestResult;
        }

        $hadPrimary = $contact->email !== null && trim($contact->email) !== '';

        $known = ContactEmail::where('contact_id', $contact->id)->pluck('email')
            ->map(ContactEmails::normalize(...))
            ->flip()
            ->all();

        $added = $typos = $others = 0;
        $lines = $emails = [];

        Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('type', MessageType::Inbound->value)
            // Nothing of a shared address book contact is the client's own e-mail, not even its name.
            ->where('kind', '!=', MessageKind::Contacts->value)
            ->chunkById(200, function ($messages) use ($contact, $conversation, $alerts, &$known, &$added, &$typos, &$others, &$lines, &$emails): void {
                foreach ($messages as $message) {
                    foreach (EmailExtractor::extract($message->body) as $email) {
                        if (isset($known[$email])) {
                            continue;
                        }

                        $known[$email] = true;
                        $suggestion = EmailExtractor::suspectedTypo($email);
                        $owner = $suggestion === null ? $this->otherOwner($email, $contact->id) : null;
                        $alert = $suggestion !== null
                            ? ContactEmailAlert::SuspectedTypo
                            : ($owner !== null ? ContactEmailAlert::OtherContact : null);

                        $row = ContactEmail::create([
                            'contact_id' => $contact->id,
                            'email' => $email,
                            'source' => ContactEmailSource::Conversation,
                            'message_id' => $message->id,
                            'alert' => $alert,
                            'alert_conversation_id' => $alert !== null && $alerts ? $conversation->id : null,
                        ]);

                        ContactEmails::adopt($row);
                        $added++;
                        $emails[] = ['contact_id' => $contact->id, 'email' => $email, 'alert' => $alert];

                        if ($suggestion !== null) {
                            $typos++;
                            $lines[] = "• {$email} parece erro de digitação (seria {$suggestion}?)";
                        } elseif ($owner !== null) {
                            $others++;
                            $lines[] = "• {$email} já está no contato {$owner->name}.";
                        }
                    }
                }
            });

        if ($alerts && $lines !== []) {
            if ($others > 0) {
                $lines[] = self::OTHER_CONTACT_ADVICE;
            }

            Message::create([
                'conversation_id' => $conversation->id,
                'type' => MessageType::Note,
                'kind' => MessageKind::Text,
                'user_id' => null,
                'sender_name' => 'Lara Atende',
                'body' => self::ALERT_HEADER."\n".implode("\n", $lines),
                'meta' => ['note' => Message::NOTE_EMAIL_ALERT],
                'delivery_status' => null,
                'whatsapp_number_id' => null,
            ]);
            $noted = true;
        }

        $primaryNow = $contact->fresh()?->email;

        return new HarvestResult(
            added: $added,
            firstEmail: ! $hadPrimary && $primaryNow !== null ? 1 : 0,
            suspectedTypos: $typos,
            otherContact: $others,
            emails: $emails,
        );
    }

    /**
     * The real, not trashed contact that has this address active, if any.
     */
    private function otherOwner(string $email, int $contactId): ?Contact
    {
        $other = ContactEmail::active()
            ->where('email', $email)
            ->where('contact_id', '!=', $contactId)
            ->whereHas('contact', fn ($q) => $q->where('is_simulation', false)->whereNull('deleted_at'))
            ->orderBy('id')
            ->first();

        return $other?->contact;
    }
}
