<?php

namespace App\Jobs;

use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Message;
use App\Services\Speech\AssistantUnavailableException;
use App\Services\Speech\EmptyTranscriptException;
use App\Services\Speech\SpeechToText;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Services\Whatsapp\WhatsappMediaUnavailable;
use App\Support\ImageCompressor;
use App\Support\MediaMime;
use App\Support\Realtime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Download the audio, image or PDF the lead sent, store it on S3 (pictures reduced to 1024px
 * JPEG) and, for audio, replace the "Transcrevendo…" body with the transcript the team reads
 * in the Chat.
 */
class ProcessInboundMedia implements ShouldQueue
{
    use Queueable;

    public const string QUEUE = 'media';

    public const int DOCUMENT_MAX_BYTES = 10 * 1024 * 1024;

    public const int TRANSCRIPT_LIMIT = 4000;

    public const string TRANSCRIBE_FAILED = 'Não foi possível transcrever o áudio';

    public const string NO_SPEECH = 'Áudio sem fala reconhecível';

    public const string DOCUMENT_UNSUPPORTED = '[Documento não suportado]';

    public const string NOT_PDF = 'Documento não é PDF';

    public const string IMAGE_UNREADABLE = 'Imagem não reconhecida';

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public int $messageId)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(WhatsappCloudApi $whatsapp, SpeechToText $speech): void
    {
        $message = Message::query()->find($this->messageId);
        $mediaId = $message?->mediaId();

        if ($message === null || $mediaId === null || $message->media_path !== null || ! $message->kind->downloadsMedia()) {
            return;
        }

        try {
            $media = $whatsapp->downloadMedia($mediaId, $message->kind === MessageKind::Document ? self::DOCUMENT_MAX_BYTES : null);
        } catch (WhatsappMediaUnavailable $e) {
            if ($e->permanent) {
                $this->giveUp($message, $e->getMessage(), $message->kind === MessageKind::Document ? self::DOCUMENT_UNSUPPORTED : null);

                return;
            }

            throw $e;
        }

        $mime = MediaMime::normalize($media['mime']) ?? 'application/octet-stream';

        if ($message->kind === MessageKind::Document && ($mime !== 'application/pdf' || strlen($media['bytes']) > self::DOCUMENT_MAX_BYTES)) {
            $this->giveUp($message, $mime !== 'application/pdf' ? self::NOT_PDF : WhatsappMediaUnavailable::TOO_BIG, self::DOCUMENT_UNSUPPORTED);

            return;
        }

        $bytes = $media['bytes'];

        if ($message->kind === MessageKind::Image) {
            try {
                $bytes = (new ImageCompressor)->compress($bytes)['binary'];
                $mime = 'image/jpeg';
            } catch (RuntimeException) {
                $this->giveUp($message, self::IMAGE_UNREADABLE);

                return;
            }
        }

        $path = sprintf('%s/%d/%s.%s', Message::MEDIA_DIRECTORY, $message->conversation_id, Str::uuid(), MediaMime::extension($mime));
        Storage::disk(Message::MEDIA_DISK)->put($path, $bytes);

        $attributes = ['media_path' => $path, 'media_mime' => $mime];

        if ($message->kind === MessageKind::Audio) {
            $attributes = [...$attributes, ...$this->transcribe($speech, $bytes, $mime, $message)];
        }

        $message->update($attributes);
        $this->refreshPreview($message);
    }

    public function failed(?Throwable $exception): void
    {
        $message = Message::query()->find($this->messageId);

        if ($message !== null && $message->media_path === null) {
            $this->giveUp($message, $exception?->getMessage() ?? 'Falha ao baixar a mídia');
        }
    }

    /**
     * @return array{body: string, meta: array<string, mixed>}
     */
    private function transcribe(SpeechToText $speech, string $bytes, string $mime, Message $message): array
    {
        $meta = $message->meta ?? [];

        try {
            $text = trim($speech->transcribe($bytes, $mime));
        } catch (EmptyTranscriptException) {
            return ['body' => self::NO_SPEECH, 'meta' => [...$meta, 'transcription' => Message::TRANSCRIPTION_NO_SPEECH]];
        } catch (AssistantUnavailableException $e) {
            return ['body' => self::TRANSCRIBE_FAILED, 'meta' => [...$meta, 'transcription' => Message::TRANSCRIPTION_FAILED, 'error' => $e->getMessage()]];
        }

        if ($text === '') {
            return ['body' => self::NO_SPEECH, 'meta' => [...$meta, 'transcription' => Message::TRANSCRIPTION_NO_SPEECH]];
        }

        return ['body' => mb_substr($text, 0, self::TRANSCRIPT_LIMIT), 'meta' => [...$meta, 'transcription' => Message::TRANSCRIPTION_DONE]];
    }

    /**
     * Record a permanent failure. Audio gets a readable body; images keep theirs.
     */
    private function giveUp(Message $message, string $error, ?string $body = null): void
    {
        $meta = [...($message->meta ?? []), 'error' => $error];
        $attributes = ['meta' => $meta];

        if ($message->kind === MessageKind::Audio) {
            $meta['transcription'] = Message::TRANSCRIPTION_FAILED;
            $attributes = ['meta' => $meta, 'body' => $body ?? self::TRANSCRIBE_FAILED];
        } elseif ($body !== null) {
            $attributes['body'] = $body;
        }

        $message->update($attributes);
        $this->refreshPreview($message);
    }

    /**
     * Keep the list preview in sync when the message is still the latest activity.
     */
    private function refreshPreview(Message $message): void
    {
        $conversation = $message->conversation;
        $latestActivityId = $conversation->messages()
            ->whereIn('type', [MessageType::Inbound, MessageType::Outbound, MessageType::Ai])
            ->max('id');

        if ((int) $latestActivityId === $message->id) {
            $conversation->recordActivity($message);
        }

        Realtime::conversationChanged($message->conversation_id);
    }
}
