<?php

namespace App\Actions\Whatsapp;

use App\Actions\Atendimento\ReceiveWhatsappMessage;
use App\Actions\Atendimento\RecordWhatsappStatuses;
use App\Support\InboundWhatsappMessage;
use App\Support\MetaWebhookOutcome;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records a Meta webhook of the started company, whose signature was already checked (CT-02). Every change of the
 * field `messages` of every entry is handled in the order it came: each message goes through
 * `ReceiveWhatsappMessage` with the number that received it, and the delivery statuses through
 * `RecordWhatsappStatuses`, the same way the integrations route does. Any other field, and a body that is not a
 * WhatsApp event, records nothing. A refused, ignored or duplicated item is a normal outcome of the Actions.
 *
 * Each message and each delivery status is handled on its own: an unexpected failure of one item is logged with
 * only its Meta id and the class of the exception (never the content), the batch goes on and the outcome is marked
 * `failed`, so Meta delivers the batch again; what was already recorded then comes back as a duplicate (RF-22).
 */
class HandleMetaWebhook
{
    public const string WHATSAPP_OBJECT = 'whatsapp_business_account';

    public const string MESSAGES_FIELD = 'messages';

    public const string FAILURE_LOG = 'Webhook da Meta: item do lote falhou por erro inesperado';

    private bool $failed = false;

    public function __construct(
        private ReceiveWhatsappMessage $receive,
        private RecordWhatsappStatuses $recordStatuses,
    ) {}

    public function handle(string $rawBody): MetaWebhookOutcome
    {
        $this->failed = false;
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

        return new MetaWebhookOutcome(failed: $this->failed);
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

        foreach (self::listOfObjects($value['messages'] ?? null) as $item) {
            if (! self::isFilledText($item['id'] ?? null) || ! self::isFilledText($item['from'] ?? null)) {
                continue;
            }

            $this->guarded($item['id'], fn () => $this->receive->handle(InboundWhatsappMessage::fromMeta($item, $contacts), $phoneNumberId));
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
