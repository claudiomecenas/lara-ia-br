<?php

namespace App\Actions\Atendimento;

use App\Enums\ContactSource;
use App\Enums\InboundStatus;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\ProcessInboundMedia;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use App\Support\ContactContext;
use App\Support\InboundResult;
use App\Support\InboundWhatsappMessage;
use App\Support\PhoneNormalizer;
use App\Support\RefusedWhatsappNumberAlerter;
use Illuminate\Support\Facades\DB;

/**
 * Register one WhatsApp message from the Meta webhook: find or create the contact by phone,
 * use the open conversation or open a new one in the AI stage, record the message and queue
 * the media download. A new conversation gets the contact's snapshot from the LaraTransfer
 * (outside the transaction). Delivered twice (same wamid), it answers with what was already stored.
 */
class ReceiveWhatsappMessage
{
    public function __construct(
        private OpenConversation $openConversation,
        private RecordInboundMessage $recordInboundMessage,
        private ContactContext $contactContext,
        private RecordConversationEvent $recordEvent,
        private RefusedWhatsappNumberAlerter $refusedNumbers,
    ) {}

    /**
     * @param  string|null  $phoneNumberId  id of the company number that received the message (`metadata.phone_number_id`)
     */
    public function handle(InboundWhatsappMessage $inbound, ?string $phoneNumberId = null): InboundResult
    {
        if ($inbound->isReaction()) {
            return InboundResult::ignored($inbound->wamid);
        }

        $number = null;

        // The Meta account holds other numbers (the drivers' one): what arrives by a number the
        // panel does not know never becomes a lead. Until the first number is registered, and for
        // events without the receiving number, everything is accepted as before.
        if ($phoneNumberId !== null && WhatsappNumber::query()->exists()) {
            $number = WhatsappNumber::findByPhoneNumberId($phoneNumberId);

            if ($number === null || ! $number->is_active) {
                $this->refusedNumbers->report($phoneNumberId);

                return InboundResult::invalid($inbound->wamid, "Número não cadastrado: {$phoneNumberId}");
            }
        }

        $phone = PhoneNormalizer::key('+'.$inbound->waId);

        if ($phone === null) {
            return InboundResult::invalid($inbound->wamid, "Telefone não reconhecido: {$inbound->waId}");
        }

        $result = DB::transaction(function () use ($inbound, $phone, $number): InboundResult {
            // Serializa entregas simultâneas do mesmo telefone (Postgres é o único banco do projeto).
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [$phone]);

            $existing = Message::query()->where('wamid', $inbound->wamid)->first();

            if ($existing !== null) {
                return InboundResult::duplicate($inbound->wamid, $existing, $existing->conversation);
            }

            $contact = Contact::findByPhoneWithTrashed($phone, lock: true);

            if ($contact === null) {
                $contact = Contact::query()->create([
                    'name' => $inbound->profileName ?? PhoneNormalizer::format($phone) ?? $phone,
                    'phone' => $phone,
                    'source' => ContactSource::Whatsapp,
                ]);
            } else {
                if ($contact->trashed()) {
                    $contact->restore();
                }

                if ($contact->hasPlaceholderName() && $inbound->profileName !== null && trim($inbound->profileName) !== '') {
                    $contact->update(['name' => trim($inbound->profileName)]);
                }
            }

            $conversation = Conversation::query()->open()->where('contact_id', $contact->id)->first();
            $opened = $conversation === null;
            $conversation ??= $this->openConversation->handle($contact, $this->stageForNewConversation());

            $message = $this->recordInboundMessage->handle($conversation, $inbound->body, $inbound, $number);

            $this->noteWhatsappOrigin($conversation, $contact, $inbound, $number);

            if ($opened) {
                $this->noteRegisteredElsewhere($conversation, $contact, $phone);
            }

            return InboundResult::recorded($inbound->wamid, $message, $conversation, $opened);
        });

        // Fora da transação: um LaraTransfer lento não segura a trava da conversa.
        if ($result->status === InboundStatus::Recorded && $result->openedConversation && $result->conversation !== null) {
            $this->contactContext->capture($result->conversation);
        }

        if ($result->status === InboundStatus::Recorded && $inbound->downloadsMedia() && $result->message !== null) {
            ProcessInboundMedia::dispatch($result->message->id);
        }

        return $result;
    }

    /**
     * The conversation belongs to the number the client last wrote to, and every message of the
     * client reopens the 24 hour window. The Meta id of the contact is what replies are sent to.
     */
    private function noteWhatsappOrigin(Conversation $conversation, Contact $contact, InboundWhatsappMessage $inbound, ?WhatsappNumber $number): void
    {
        $conversation->refresh();
        $changes = ['last_inbound_at' => now()];

        if ($number !== null && $conversation->whatsapp_number_id !== $number->id) {
            if ($conversation->whatsapp_number_id !== null) {
                $this->recordEvent->handle($conversation, "Cliente passou a escrever pelo número {$number->label} ({$number->formattedPhone()})");
            }

            $changes['whatsapp_number_id'] = $number->id;
        }

        $conversation->forceFill($changes)->save();

        if ($contact->wa_id !== $inbound->waId) {
            $contact->forceFill(['wa_id' => $inbound->waId])->save();
        }
    }

    /**
     * The number is registered as the old or extra number of another real contact: the team is told
     * once per opened conversation. An internal note, so it is no activity and sends nothing.
     */
    private function noteRegisteredElsewhere(Conversation $conversation, Contact $contact, string $phone): void
    {
        $registration = ContactPhone::ownerOf($phone, $contact->id);

        if ($registration === null) {
            return;
        }

        $kind = mb_strtolower($registration->kind->label());
        $ownerPhone = PhoneNormalizer::format($registration->contact->phone) ?? $registration->contact->phone;

        Message::create([
            'conversation_id' => $conversation->id,
            'type' => MessageType::Note,
            'kind' => MessageKind::Text,
            'user_id' => null,
            'sender_name' => 'Lara Atende',
            'body' => "Este número está registrado como {$kind} de {$registration->contact->name} ({$ownerPhone}). Pergunte ao cliente se ele realmente usa os dois números. Se for a mesma pessoa, avise a gerência para unir os contatos.",
            'meta' => ['note' => Message::NOTE_PHONE_ALERT],
            'delivery_status' => null,
            'whatsapp_number_id' => null,
        ]);
    }

    private function stageForNewConversation(): Stage
    {
        return Stage::aiStage()
            ?? Stage::firstHumanStage()
            ?? throw new ConversationActionNotAllowed('Nenhuma etapa ativa para receber a conversa');
    }
}
