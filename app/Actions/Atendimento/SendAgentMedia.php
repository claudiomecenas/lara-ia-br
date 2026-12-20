<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\ChecksReplyTarget;
use App\Actions\Atendimento\Concerns\ChecksWhatsappDelivery;
use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Actions\Atendimento\Concerns\RecordsTeamMessage;
use App\Enums\DeliveryStatus;
use App\Enums\MessageKind;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Support\ImageCompressor;
use App\Support\MediaMime;
use Closure;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SendAgentMedia
{
    use ChecksReplyTarget;
    use ChecksWhatsappDelivery;
    use LocksConversation;
    use RecordsTeamMessage;

    public const int MAX_FILES = 10;

    public const int MAX_IMAGE_BYTES = 10 * 1024 * 1024;

    public const int MAX_DOCUMENT_BYTES = 10 * 1024 * 1024;

    public const int MAX_AUDIO_BYTES = 16 * 1024 * 1024;

    public const int MAX_CAPTION = 1024;

    /** Pictures above this are refused before GD decodes them (a decoded bitmap takes ~4 bytes a pixel). */
    public const int MAX_IMAGE_PIXELS = 40_000_000;

    private const string NOT_ACCEPTED = 'Tipo de arquivo não aceito: %s. Envie JPG, PNG ou PDF';

    /** @var list<string> */
    private const array IMAGE_MIMES = ['image/jpeg', 'image/png'];

    /** @var list<string> */
    private const array AUDIO_MIMES = ['audio/ogg', 'audio/opus', 'application/ogg'];

    private const string NOT_STORED = 'Não foi possível guardar o arquivo; tente de novo';

    private const string AUDIO_NOT_ACCEPTED = 'Formato de áudio não aceito. Grave de novo pelo microfone';

    public function __construct(
        private AcceptConversation $acceptConversation,
        private TransferConversation $transferConversation,
        private WhatsappCloudApi $whatsapp,
    ) {}

    /**
     * Store the files an attendant sends (pictures, PDFs or one voice note), one message each, in
     * order, and queue their delivery as one chain. The caption goes with the first file. Everything
     * is checked before anything is written; a failure halfway leaves no message and no file behind.
     *
     * @param  list<UploadedFile>  $files
     * @return Collection<int, Message>
     */
    public function handle(Conversation $conversation, User $user, array $files, ?string $caption = null, ?int $replyToMessageId = null): Collection
    {
        $caption = $caption === null || trim($caption) === '' ? null : $caption;

        $incoming = array_map(fn (UploadedFile $file): array => [
            'name' => $file->getClientOriginalName(),
            'size' => (int) $file->getSize(),
            'mime' => $this->detectMime($file),
            'read' => fn (): string => $this->read($file),
        ], $files);

        return $this->send($conversation, $user, $incoming, $caption, $replyToMessageId);
    }

    /**
     * The same send as handle(), for files already read from the disk (a saved quick message):
     * each file is its name and its bytes, and the type comes from the bytes.
     * Meant for the stored images of quick messages; every check of handle() applies.
     *
     * @param  list<array{name: string, binary: string}>  $files
     * @return Collection<int, Message>
     */
    public function handleStored(Conversation $conversation, User $user, array $files, ?string $caption = null): Collection
    {
        $caption = $caption === null || trim($caption) === '' ? null : $caption;

        $incoming = array_map(function (array $file): array {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($file['binary']);
            $binary = $file['binary'];

            return [
                'name' => $file['name'],
                'size' => strlen($binary),
                'mime' => $mime === false ? null : $mime,
                'read' => fn (): string => $binary,
            ];
        }, $files);

        return $this->send($conversation, $user, $incoming, $caption);
    }

    /**
     * @param  list<array{name: string, size: int, mime: ?string, read: Closure(): string}>  $incoming
     * @return Collection<int, Message>
     */
    private function send(Conversation $conversation, User $user, array $incoming, ?string $caption, ?int $replyToMessageId = null): Collection
    {
        $prepared = $this->prepare($incoming, $caption);
        $written = [];

        try {
            $recorded = DB::transaction(function () use ($conversation, $user, $prepared, $caption, $replyToMessageId, &$written): array {
                $locked = $this->lockConversation($conversation);

                if (! $locked->isWritable()) {
                    throw new ConversationActionNotAllowed('Esta conversa não aceita mensagens');
                }

                $delivers = ! $locked->is_simulation && $this->whatsapp->isConfigured();

                if ($delivers) {
                    $this->ensureSendingNumber($locked);
                    $this->ensureWindowOpen($locked);
                }

                $replyTo = $this->replyTarget($locked, $replyToMessageId);
                $made = [];

                foreach ($prepared as $index => $file) {
                    $path = sprintf('%s/%d/%s.%s', Message::MEDIA_DIRECTORY, $locked->id, Str::uuid(), MediaMime::extension($file['mime']));
                    $written[] = $path;

                    // The disk does not throw: a false return is the only sign the file is not there.
                    if (! Storage::disk(Message::MEDIA_DISK)->put($path, $file['binary'])) {
                        throw new ConversationActionNotAllowed(self::NOT_STORED);
                    }

                    $meta = [];

                    if ($index === 0 && $caption !== null) {
                        $meta['caption'] = $caption;
                    }

                    if ($file['kind'] === MessageKind::Document) {
                        $meta['filename'] = $file['name'];
                    }

                    $body = $index === 0 && $caption !== null ? $caption : $file['label'];

                    $made[] = $this->recordTeamMessage($locked, $user, $body, $meta === [] ? null : $meta, $delivers, $file['kind'], $path, $file['mime'], $index === 0 ? $replyTo : null);
                }

                return $made;
            });
        } catch (Throwable $e) {
            Storage::disk(Message::MEDIA_DISK)->delete($written);

            throw $e;
        }

        $ids = array_map(fn (Message $message): int => $message->id, $recorded);

        if ($recorded[0]->delivery_status === DeliveryStatus::Pending) {
            DeliverWhatsappMessage::dispatch($ids[0], array_slice($ids, 1))->afterCommit();
        }

        $conversation->refresh();

        return new Collection($recorded);
    }

    /**
     * @param  list<array{name: string, size: int, mime: ?string, read: Closure(): string}>  $files
     * @return list<array{kind: MessageKind, mime: string, binary: string, name: string, label: string}>
     */
    private function prepare(array $files, ?string $caption): array
    {
        if ($files === [] || count($files) > self::MAX_FILES) {
            throw new ConversationActionNotAllowed('Envie de 1 a 10 arquivos por vez');
        }

        if ($caption !== null && mb_strlen($caption) > self::MAX_CAPTION) {
            throw new ConversationActionNotAllowed('O texto junto do arquivo pode ter no máximo 1024 caracteres');
        }

        $prepared = [];

        foreach ($files as $file) {
            $name = $file['name'];
            $mime = MediaMime::normalize($file['mime']);
            $size = $file['size'];

            if ($mime !== null && in_array($mime, self::AUDIO_MIMES, true)) {
                if (count($files) > 1) {
                    throw new ConversationActionNotAllowed('Envie o áudio sozinho');
                }

                if ($size > self::MAX_AUDIO_BYTES) {
                    throw new ConversationActionNotAllowed('O áudio passa de 16 MB');
                }

                $prepared[] = ['kind' => MessageKind::Audio, 'mime' => 'audio/ogg', 'binary' => $file['read'](), 'name' => $name, 'label' => '[Áudio]'];

                continue;
            }

            if ($mime !== null && in_array($mime, self::IMAGE_MIMES, true)) {
                if ($size > self::MAX_IMAGE_BYTES) {
                    throw new ConversationActionNotAllowed("{$name} passa de 10 MB");
                }

                $binary = $file['read']();
                $dimensions = @getimagesizefromstring($binary);

                if ($dimensions !== false && $dimensions[0] * $dimensions[1] > self::MAX_IMAGE_PIXELS) {
                    throw new ConversationActionNotAllowed("Foto muito grande: {$name}. Envie uma foto de até 40 megapixels");
                }

                try {
                    $binary = (new ImageCompressor)->compress($binary)['binary'];
                } catch (RuntimeException) {
                    throw new ConversationActionNotAllowed("Imagem não reconhecida: {$name}");
                }

                $prepared[] = ['kind' => MessageKind::Image, 'mime' => 'image/jpeg', 'binary' => $binary, 'name' => $name, 'label' => '[Imagem]'];

                continue;
            }

            if ($mime === 'application/pdf') {
                if ($size > self::MAX_DOCUMENT_BYTES) {
                    throw new ConversationActionNotAllowed("{$name} passa de 10 MB");
                }

                $prepared[] = ['kind' => MessageKind::Document, 'mime' => 'application/pdf', 'binary' => $file['read'](), 'name' => $name, 'label' => "[Documento] {$name}"];

                continue;
            }

            if ($mime !== null && $this->looksLikeAudio($mime)) {
                throw new ConversationActionNotAllowed(self::AUDIO_NOT_ACCEPTED);
            }

            throw new ConversationActionNotAllowed(sprintf(self::NOT_ACCEPTED, $name));
        }

        return $prepared;
    }

    /**
     * A sound the voice note does not take (MP3, WAV, M4A, an Ogg video…): the attendant is sent
     * back to the microphone instead of the list of file types.
     */
    private function looksLikeAudio(string $mime): bool
    {
        return str_starts_with($mime, 'audio/') || in_array($mime, ['video/ogg', 'video/webm', 'application/ogg'], true);
    }

    /**
     * The type from the content itself: the client's extension and mime are never trusted.
     */
    protected function detectMime(UploadedFile $file): ?string
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file->getRealPath());

        return $mime === false ? null : $mime;
    }

    private function read(UploadedFile $file): string
    {
        $content = file_get_contents($file->getRealPath());

        if ($content === false) {
            throw new ConversationActionNotAllowed("Não foi possível ler o arquivo: {$file->getClientOriginalName()}");
        }

        return $content;
    }
}
