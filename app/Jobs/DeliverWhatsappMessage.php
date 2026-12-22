<?php

namespace App\Jobs;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\DeliveryStatus;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Message;
use App\Models\WhatsappNumber;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Services\Whatsapp\WhatsappSendFailed;
use App\Support\Realtime;
use App\Support\WhatsappErrors;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Delivers one message of the team, or one reply of the AI, to the contact over the Meta Cloud API. The queue retries only
 * failures that provably never reached Meta; a refusal, or an attempt Meta did not confirm,
 * marks the message as failed with the reason the team reads. Meta has no idempotency key, so
 * a message that already has the id Meta gave it, or whose delivery died halfway, is never sent
 * again by itself.
 */
class DeliverWhatsappMessage implements ShouldQueue
{
    use LocksConversation;
    use Queueable;

    public const string QUEUE = 'whatsapp';

    public const string NO_ACTIVE_NUMBER = 'Nenhum número do WhatsApp ativo';

    public const string NO_ANSWER = 'A Meta não respondeu; tente de novo';

    public const string UNCONFIRMED = 'Sem confirmação da Meta: confira com o cliente antes de reenviar';

    public const string MEDIA_MISSING = 'Arquivo não encontrado';

    /** Keeps the name plus the 4,000 characters of a message under the 4,096 Meta accepts. */
    public const int MAX_NAME = 80;

    public int $tries = 3;

    /**
     * Above the HTTP timeouts of one delivery (upload 5 + 30 s, send 5 + 15 s, plus the S3 read), so
     * the worker never kills a job in the middle of a send before the client gives up by itself.
     */
    public int $timeout = 90;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /**
     * @param  list<int>  $then  messages to deliver after this one, in order
     */
    public function __construct(public int $messageId, public array $then = [])
    {
        $this->onQueue(self::QUEUE);
    }

    /**
     * A failure that is retried rethrows before reaching the next message: the retry hands it on.
     */
    public function handle(WhatsappCloudApi $whatsapp): void
    {
        $this->deliver($whatsapp);
        $this->dispatchNext();
    }

    private function deliver(WhatsappCloudApi $whatsapp): void
    {
        $message = $this->claim();

        if ($message === null) {
            return;
        }

        $conversation = $message->conversation;
        $number = $this->sendingNumberFor($message);

        if ($number === null) {
            $this->markFailed($message, self::NO_ACTIVE_NUMBER);

            return;
        }

        $to = $conversation->contact->whatsappRecipient();
        $template = $message->meta['template'] ?? null;
        $quote = $this->quotedWamid($message);
        $replyDropped = false;

        try {
            if (is_array($template)) {
                $wamid = $whatsapp->sendTemplate(
                    $number->phone_number_id,
                    $to,
                    (string) ($template['name'] ?? ''),
                    (string) ($template['language'] ?? ''),
                    array_values(array_map(strval(...), (array) ($template['parameters'] ?? []))),
                );
            } else {
                if (in_array($message->kind, [MessageKind::Image, MessageKind::Document, MessageKind::Audio], true)) {
                    $bytes = $message->media_path === null ? null : Storage::disk(Message::MEDIA_DISK)->get($message->media_path);

                    if ($bytes === null) {
                        $this->markFailed($message, self::MEDIA_MISSING);

                        return;
                    }

                    $filename = $message->meta['filename'] ?? null;
                    $filename = is_string($filename) && $filename !== '' ? $filename : basename((string) $message->media_path);

                    $uploadId = $whatsapp->uploadMedia($number->phone_number_id, $bytes, (string) $message->media_mime, $filename);
                    $this->store($message, ['meta' => [...($message->meta ?? []), 'upload_id' => $uploadId]]);

                    $caption = $message->meta['caption'] ?? null;

                    $send = fn (?string $replyTo): string => $whatsapp->sendMedia(
                        $number->phone_number_id,
                        $to,
                        $message->kind,
                        $uploadId,
                        is_string($caption) ? $caption : null,
                        $message->kind === MessageKind::Document ? $filename : null,
                        $replyTo,
                    );
                } else {
                    $send = fn (?string $replyTo): string => $whatsapp->sendText($number->phone_number_id, $to, $this->signedText($message), $replyTo);
                }

                try {
                    $wamid = $send($quote);
                } catch (WhatsappSendFailed $e) {
                    // Meta answered with an error, so the message with the quote surely did not leave:
                    // it goes once more, plain. Anything that may have reached Meta is never sent again.
                    if ($quote === null || $e->transient || $e->unconfirmed) {
                        throw $e;
                    }

                    $wamid = $send(null);
                    $replyDropped = true;
                }
            }
        } catch (WhatsappSendFailed $e) {
            if ($e->transient) {
                // It never reached Meta: release the claim so the next try of the queue sends.
                $this->store($message, ['meta' => $this->deliveryMeta($message, ['sending' => false])]);

                throw $e;
            }

            $this->markFailed($message, $e->unconfirmed ? self::UNCONFIRMED : WhatsappErrors::describe($e->metaCode, $e->getMessage()));

            return;
        }

        $this->store($message, [
            'wamid' => $wamid,
            'delivery_status' => DeliveryStatus::Sent,
            'delivery_error' => null,
            'meta' => $this->deliveryMeta($message, [
                'sending' => false,
                'sent_at' => now()->toIso8601String(),
                ...($replyDropped ? ['reply_dropped' => true] : []),
            ]),
        ]);
    }

    /**
     * The id Meta gave the message this one answers, so the contact sees the quote. None when the
     * quoted message is gone or never got an id, or when Meta already refused this quote once.
     */
    private function quotedWamid(Message $message): ?string
    {
        if (($message->meta['delivery']['reply_dropped'] ?? false) === true) {
            return null;
        }

        return $message->replyTo?->wamid;
    }

    /**
     * The text as the contact reads it: the name of who answers in bold on the first line, so the
     * contact knows who is talking among the many people of the team. The stored body stays as
     * typed (the panel already shows the name); templates, captions and the replies of the AI go
     * out as they are.
     */
    private function signedText(Message $message): string
    {
        if ($message->type === MessageType::Ai) {
            return $message->body;
        }

        $name = Str::squish(str_replace('*', '', (string) $message->sender_name));

        return $name === '' ? $message->body : '*'.rtrim(Str::limit($name, self::MAX_NAME, ''))."*\n".$message->body;
    }

    /**
     * A template goes out by the number it was sent by, kept in the message: the conversation
     * may be on another number by now, and the template only exists in that account. Without a
     * stored number (free text, templates older than the choice of number) it is the number the
     * conversation goes out by.
     */
    private function sendingNumberFor(Message $message): ?WhatsappNumber
    {
        $stored = $message->meta['template']['whatsapp_number_id'] ?? null;

        if (is_int($stored)) {
            return WhatsappNumber::query()->whereKey($stored)->where('is_active', true)->first();
        }

        return $message->conversation->sendingNumber();
    }

    /**
     * The tries ran out on failures that never reached Meta: the team decides whether to try again.
     */
    public function failed(Throwable $exception): void
    {
        $message = $this->pendingMessage();

        if ($message !== null) {
            $this->markFailed($message, self::NO_ANSWER);
        }

        $this->dispatchNext();
    }

    private function dispatchNext(): void
    {
        if ($this->then === []) {
            return;
        }

        $rest = $this->then;
        $next = array_shift($rest);

        self::dispatch($next, $rest);
    }

    /**
     * Takes the message for this run, under a row lock, so two workers never send it twice.
     * A message already marked as being sent means an earlier run died between calling Meta
     * and storing the answer: Meta may have delivered it, so it is not sent again.
     */
    private function claim(): ?Message
    {
        $interrupted = false;

        $claimed = DB::transaction(function () use (&$interrupted): bool {
            $locked = Message::query()->lockForUpdate()->find($this->messageId);

            if ($locked === null || $locked->delivery_status !== DeliveryStatus::Pending || $locked->wamid !== null) {
                return false;
            }

            if (($locked->meta['delivery']['sending'] ?? false) === true) {
                $interrupted = true;

                return false;
            }

            $locked->forceFill(['meta' => $this->deliveryMeta($locked, ['sending' => true])])->save();

            return true;
        });

        $message = $this->pendingMessage();

        if ($message === null) {
            return null;
        }

        if ($interrupted) {
            $this->markFailed($message, self::UNCONFIRMED);

            return null;
        }

        return $claimed ? $message : null;
    }

    /**
     * The message, only while it still has to leave: pending, without the id Meta gives on
     * acceptance, in a conversation that is not simulated.
     */
    private function pendingMessage(): ?Message
    {
        $message = Message::query()
            ->with(['conversation.contact', 'conversation.whatsappNumber', 'replyTo'])
            ->find($this->messageId);

        if ($message === null || $message->delivery_status !== DeliveryStatus::Pending || $message->wamid !== null) {
            return null;
        }

        if ($message->conversation->is_simulation) {
            return null;
        }

        return $message;
    }

    /**
     * @param  array<string, mixed>  $delivery
     * @return array<string, mixed>
     */
    private function deliveryMeta(Message $message, array $delivery): array
    {
        $meta = $message->meta ?? [];
        $meta['delivery'] = [...((array) ($meta['delivery'] ?? [])), ...$delivery];

        return $meta;
    }

    /**
     * A reply of the AI that did not go out leaves the lead waiting again. The conversation is locked before the
     * message is written, the order the Actions follow.
     */
    private function markFailed(Message $message, string $reason): void
    {
        DB::transaction(function () use ($message, $reason): void {
            $conversation = $message->type === MessageType::Ai ? $this->lockConversation($message->conversation) : null;

            $this->store($message, [
                'delivery_status' => DeliveryStatus::Failed,
                'delivery_error' => $reason,
                'meta' => $this->deliveryMeta($message, ['sending' => false]),
            ]);

            $conversation?->recordAiReplyFailure($message);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function store(Message $message, array $attributes): void
    {
        $message->forceFill($attributes)->save();

        Realtime::conversationChanged($message->conversation_id);
    }
}
