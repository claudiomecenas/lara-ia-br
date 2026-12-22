<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\DeliveryStatus;
use App\Enums\MessageType;
use App\Models\Message;
use App\Support\Realtime;
use App\Support\WhatsappErrors;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RecordWhatsappStatuses
{
    use LocksConversation;

    /**
     * Apply the delivery statuses of a Meta webhook (`value.statuses`) to the messages the panel
     * sent, found by the id Meta gave them. A status only moves a message forward; unknown
     * messages, the ones without a delivery status (replies of the AI from when the n8n sent them) and unknown statuses are ignored.
     *
     * @param  array<int, mixed>  $statuses
     * @return int how many times a message changed
     */
    public function handle(array $statuses): int
    {
        $applied = 0;

        foreach ($statuses as $item) {
            if (! is_array($item)) {
                continue;
            }

            $wamid = $item['id'] ?? null;
            $status = is_string($item['status'] ?? null) ? DeliveryStatus::tryFrom($item['status']) : null;

            if (! is_string($wamid) || $wamid === '' || $status === null || $status === DeliveryStatus::Pending) {
                continue;
            }

            $applied += (int) DB::transaction(fn (): bool => $this->apply($wamid, $status, $item));
        }

        return $applied;
    }

    /**
     * @param  array<mixed>  $item
     */
    private function apply(string $wamid, DeliveryStatus $status, array $item): bool
    {
        // A failure may leave the lead waiting again: the conversation is locked before the message, the order the
        // other Actions follow.
        $failedReply = $status === DeliveryStatus::Failed
            ? Message::query()->where('wamid', $wamid)->where('type', MessageType::Ai)->first()
            : null;
        $conversation = $failedReply === null ? null : $this->lockConversation($failedReply->conversation);

        $message = Message::query()->where('wamid', $wamid)->lockForUpdate()->first();

        if ($message === null || $message->delivery_status === null || ! $message->delivery_status->canBecome($status)) {
            return false;
        }

        $meta = $message->meta ?? [];
        $delivery = (array) ($meta['delivery'] ?? []);
        $delivery[$status->value.'_at'] = $this->reportedAt($item['timestamp'] ?? null)->toIso8601String();
        $meta['delivery'] = $delivery;

        $message->forceFill([
            'delivery_status' => $status,
            'delivery_error' => $status === DeliveryStatus::Failed ? $this->reason($item['errors'] ?? null) : null,
            'meta' => $meta,
        ])->save();

        $conversation?->recordAiReplyFailure($message);

        Realtime::conversationChanged($message->conversation_id);

        return true;
    }

    private function reportedAt(mixed $timestamp): CarbonImmutable
    {
        return is_numeric($timestamp) ? CarbonImmutable::createFromTimestampUTC((int) $timestamp) : CarbonImmutable::now('UTC');
    }

    private function reason(mixed $errors): string
    {
        $error = is_array($errors) && is_array($errors[0] ?? null) ? $errors[0] : [];
        $code = is_numeric($error['code'] ?? null) ? (int) $error['code'] : null;
        $text = collect([$error['message'] ?? null, $error['title'] ?? null])->first(fn (mixed $value): bool => is_string($value) && trim($value) !== '');

        return WhatsappErrors::describe($code, is_string($text) ? $text : '');
    }
}
