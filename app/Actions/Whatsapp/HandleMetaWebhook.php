<?php

namespace App\Actions\Whatsapp;

use App\Actions\Atendimento\ReceiveWhatsappMessage;
use App\Actions\Atendimento\RecordWhatsappStatuses;
use App\Enums\InboundStatus;
use App\Jobs\TriggerAiReply;
use App\Services\N8n\N8nClient;
use App\Support\InboundResult;
use App\Support\InboundWhatsappMessage;
use App\Support\MetaWebhookOutcome;
use App\Support\WhatsappNumberRegistry;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records a Meta webhook of the started company, whose signature was already checked (CT-02). Every change of the
 * field `messages` of every entry is handled in the order it came: each message goes through
 * `ReceiveWhatsappMessage` with the number that received it, and the delivery statuses through
 * `RecordWhatsappStatuses`, the same way the integrations route does. Any other field, and a body that is not a
 * WhatsApp event, records nothing. A refused, ignored or duplicated item is a normal outcome of the Actions.
 * A change whose receiving number belongs to another company in the central table records nothing either, even
 * before this company registers any number: two companies sharing one Meta application never write into each other.
 *
 * Each message and each delivery status is handled on its own: an unexpected failure of one item is logged with
 * only its Meta id and the class of the exception (never the content), the batch goes on and the outcome is marked
 * `failed`, so Meta delivers the batch again; what was already recorded then comes back as a duplicate (RF-22).
 *
 * A message recorded now in an open conversation with the AI asks the n8n for the reply, once per conversation and
 * with the newest message of the batch, by `TriggerAiReply` after the commit (RF-25 to RF-29). A duplicate, a
 * refused or ignored message, a conversation of the team and a delivery status ask for nothing; neither does the
 * batch when the n8n is not configured. Nothing about the conversation is written for that (RF-30).
 */
class HandleMetaWebhook
{
    public const string WHATSAPP_OBJECT = 'whatsapp_business_account';

    public const string MESSAGES_FIELD = 'messages';

    public const string FAILURE_LOG = 'Webhook da Meta: item do lote falhou por erro inesperado';

    public const string FOREIGN_NUMBER_LOG = 'Webhook da Meta: número de outra empresa recusado';

    private bool $failed = false;

    /** @var array<int, int> newest recorded message id, by conversation id, of the conversations with the AI */
    private array $aiReplies = [];

    public function __construct(
        private ReceiveWhatsappMessage $receive,
        private RecordWhatsappStatuses $recordStatuses,
        private N8nClient $n8n,
    ) {}

    public function handle(string $rawBody): MetaWebhookOutcome
    {
        $this->failed = false;
        $this->aiReplies = [];
        $envelope = json_decode($rawBody, true);

        if (! is_array($envelope) || ($envelope['object'] ?? null) !== self::WHATSAPP_OBJECT) {
            return new MetaWebhookOutcome;
        }

        foreach (self::listOfObjects($envelope['entry'] ?? null) as $entry) {
            foreach (self::listOfObjects($entry['changes'] ?? null) as $change) {
                if (($change['field'] ?? null) === self::MESSAGES_FIELD && is_array($change['value'] ?? null)) {
                    $this->handleValue($change['value']);
                }
            }
        }

        return new MetaWebhookOutcome(failed: $this->failed, triggeredConversations: $this->dispatchAiReplies());
    }

    /**
     * Keeps the message for the AI when it was recorded now in an open conversation the AI handles; a newer message
     * of the same conversation takes its place.
     */
    private function noteAiReply(InboundResult $result): void
    {
        $conversation = $result->conversation;

        if ($result->status !== InboundStatus::Recorded || $result->message === null || $conversation === null) {
            return;
        }

        if ($conversation->isOpen() && $conversation->isHandledByAi()) {
            $this->aiReplies[$conversation->id] = $result->message->id;
        }
    }

    /**
     * @return array<int, int> the conversations asked for a reply: id of the conversation => id of the message
     */
    private function dispatchAiReplies(): array
    {
        if ($this->aiReplies === [] || ! $this->n8n->isConfigured()) {
            return [];
        }

        foreach ($this->aiReplies as $conversationId => $messageId) {
            TriggerAiReply::dispatch($conversationId, $messageId)->afterCommit();
        }

        return $this->aiReplies;
    }

    /**
     * The `value` of one change: the object `POST /api/integrations/whatsapp/inbound` receives.
     *
     * @param  array<mixed>  $value
     */
    private function handleValue(array $value): void
    {
        $contacts = self::listOfObjects($value['contacts'] ?? null);
        $phoneNumberId = self::phoneNumberId($value['metadata'] ?? null);

        if ($phoneNumberId !== null && WhatsappNumberRegistry::isTakenByAnother($phoneNumberId)) {
            Log::warning(self::FOREIGN_NUMBER_LOG, ['phone_number_id' => $phoneNumberId]);

            return;
        }

        foreach (self::listOfObjects($value['messages'] ?? null) as $item) {
            if (! self::isFilledText($item['id'] ?? null) || ! self::isFilledText($item['from'] ?? null)) {
                continue;
            }

            $this->guarded($item['id'], fn () => $this->noteAiReply(
                $this->receive->handle(InboundWhatsappMessage::fromMeta($item, $contacts), $phoneNumberId),
            ));
        }

        foreach (self::listOfObjects($value['statuses'] ?? null) as $status) {
            $id = $status['id'] ?? null;

            $this->guarded(is_scalar($id) ? (string) $id : null, fn () => $this->recordStatuses->handle([$status]));
        }
    }

    /**
     * Runs one item of the batch. An unexpected failure is logged with the Meta id of the item and the class of the
     * exception only: the message of the exception may carry the content and is left out.
     *
     * @param  callable(): mixed  $item
     */
    private function guarded(?string $metaId, callable $item): void
    {
        try {
            $item();
        } catch (Throwable $exception) {
            $this->failed = true;

            Log::error(self::FAILURE_LOG, ['meta_id' => $metaId, 'exception_class' => $exception::class]);
        }
    }

    /**
     * Id of the company number that received the event, when Meta's metadata came along.
     */
    private static function phoneNumberId(mixed $metadata): ?string
    {
        $id = is_array($metadata) ? ($metadata['phone_number_id'] ?? null) : null;

        return is_scalar($id) && trim((string) $id) !== '' ? trim((string) $id) : null;
    }

    private static function isFilledText(mixed $value): bool
    {
        return is_string($value) && $value !== '';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function listOfObjects(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        /** @var list<array<string, mixed>> $items */
        $items = array_values(array_filter($value, 'is_array'));

        return $items;
    }
}
