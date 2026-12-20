<?php

use App\Events\ConversationChanged;
use App\Jobs\ProcessInboundMedia;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Speech\SpeechToText;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Services\Whatsapp\WhatsappMediaUnavailable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeSpeechToText;
use Tests\Support\FakeWhatsappCloudApi;

beforeEach(function () {
    Storage::fake('s3');
    $this->conversation = Conversation::factory()->create(['last_message_preview' => 'Transcrevendo…']);
    $this->whatsapp = fn (FakeWhatsappCloudApi $fake) => app()->instance(WhatsappCloudApi::class, $fake);
    $this->speech = fn (FakeSpeechToText $fake) => app()->instance(SpeechToText::class, $fake);
    ($this->whatsapp)(FakeWhatsappCloudApi::returning('OGGbytes', 'audio/ogg; codecs=opus'));
    ($this->speech)(FakeSpeechToText::returning('Quero um orçamento para amanhã às 6h.'));
});

it('downloads an audio, stores it, transcribes it and refreshes the preview', function () {
    $message = Message::factory()->for($this->conversation)->audio('media-1')->create();

    ProcessInboundMedia::dispatchSync($message->id);

    $message->refresh();
    expect($message->media_path)->toStartWith("whatsapp/{$this->conversation->id}/")
        ->and($message->media_path)->toEndWith('.ogg')
        ->and($message->media_mime)->toBe('audio/ogg')
        ->and($message->body)->toBe('Quero um orçamento para amanhã às 6h.')
        ->and($message->transcriptionStatus())->toBe(Message::TRANSCRIPTION_DONE)
        ->and($message->mediaId())->toBe('media-1')
        ->and($this->conversation->refresh()->last_message_preview)->toBe('Quero um orçamento para amanhã às 6h.');
    Storage::disk('s3')->assertExists((string) $message->media_path);
    expect(Storage::disk('s3')->get((string) $message->media_path))->toBe('OGGbytes');
});

it('cuts the transcript at 4000 characters', function () {
    ($this->speech)(FakeSpeechToText::returning(str_repeat('a', 5000)));
    $message = Message::factory()->for($this->conversation)->audio()->create();

    ProcessInboundMedia::dispatchSync($message->id);

    expect(mb_strlen($message->refresh()->body))->toBe(ProcessInboundMedia::TRANSCRIPT_LIMIT);
});

it('leaves the preview alone when a newer message exists', function () {
    $audio = Message::factory()->for($this->conversation)->audio()->create();
    Message::factory()->for($this->conversation)->create(['body' => 'Mensagem mais nova']);
    $this->conversation->forceFill(['last_message_preview' => 'Mensagem mais nova'])->save();

    ProcessInboundMedia::dispatchSync($audio->id);

    expect($this->conversation->refresh()->last_message_preview)->toBe('Mensagem mais nova');
});

it('marks audio without speech and audio the provider could not transcribe', function () {
    ($this->speech)(FakeSpeechToText::empty());
    $silent = Message::factory()->for($this->conversation)->audio()->create();
    ProcessInboundMedia::dispatchSync($silent->id);

    expect($silent->refresh()->body)->toBe(ProcessInboundMedia::NO_SPEECH)
        ->and($silent->transcriptionStatus())->toBe(Message::TRANSCRIPTION_NO_SPEECH)
        ->and($silent->media_path)->not->toBeNull();

    ($this->speech)(FakeSpeechToText::failing());
    $failed = Message::factory()->for($this->conversation)->audio()->create();
    ProcessInboundMedia::dispatchSync($failed->id);

    expect($failed->refresh()->body)->toBe(ProcessInboundMedia::TRANSCRIBE_FAILED)
        ->and($failed->transcriptionStatus())->toBe(Message::TRANSCRIPTION_FAILED)
        ->and($failed->media_path)->not->toBeNull()
        ->and($this->conversation->refresh()->last_message_preview)->toBe(ProcessInboundMedia::TRANSCRIBE_FAILED);
});

it('stores an image reduced to 1024px as jpeg, without transcribing', function () {
    ($this->whatsapp)(FakeWhatsappCloudApi::returning(pngBytes(2000, 1000), 'image/png'));
    $speech = FakeSpeechToText::returning('nunca');
    ($this->speech)($speech);
    $message = Message::factory()->for($this->conversation)->image('img-1', 'Minhas malas')->create();

    ProcessInboundMedia::dispatchSync($message->id);

    expect($message->refresh()->media_path)->toEndWith('.jpg')
        ->and($message->media_mime)->toBe('image/jpeg')
        ->and($message->body)->toBe('Minhas malas')
        ->and($speech->received)->toBe([]);

    [$width, $height] = (array) getimagesizefromstring((string) Storage::disk('s3')->get((string) $message->media_path));
    expect($width)->toBe(1024)->and($height)->toBe(512);
});

it('marks an image the server cannot decode without storing it', function () {
    ($this->whatsapp)(FakeWhatsappCloudApi::returning('isto não é uma imagem', 'image/jpeg'));
    $message = Message::factory()->for($this->conversation)->image('img-2')->create();

    ProcessInboundMedia::dispatchSync($message->id);

    expect($message->refresh()->media_path)->toBeNull()
        ->and($message->body)->toBe('[Imagem]')
        ->and($message->meta['error'])->toBe(ProcessInboundMedia::IMAGE_UNREADABLE)
        ->and(Storage::disk('s3')->allFiles())->toBe([]);
});

it('stores a pdf and refuses other documents', function () {
    ($this->whatsapp)($fake = FakeWhatsappCloudApi::returning('%PDF-1.7', 'application/pdf'));
    $pdf = Message::factory()->for($this->conversation)->document()->create();
    ProcessInboundMedia::dispatchSync($pdf->id);

    expect($pdf->refresh()->media_path)->toEndWith('.pdf')
        ->and($fake->requested)->toBe([['media-document-1', ProcessInboundMedia::DOCUMENT_MAX_BYTES]]);

    ($this->whatsapp)(FakeWhatsappCloudApi::returning('PK..', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
    $docx = Message::factory()->for($this->conversation)->document('doc-2', 'proposta.docx')->create();
    ProcessInboundMedia::dispatchSync($docx->id);

    expect($docx->refresh()->media_path)->toBeNull()
        ->and($docx->body)->toBe(ProcessInboundMedia::DOCUMENT_UNSUPPORTED)
        ->and($docx->meta['error'])->toBe('Documento não é PDF')
        ->and(Storage::disk('s3')->allFiles())->toHaveCount(1);
});

it('accepts a pdf of exactly 10 MB and refuses one byte more', function () {
    ($this->whatsapp)(FakeWhatsappCloudApi::returning(str_repeat('x', ProcessInboundMedia::DOCUMENT_MAX_BYTES), 'application/pdf'));
    $exact = Message::factory()->for($this->conversation)->document()->create();
    ProcessInboundMedia::dispatchSync($exact->id);
    expect($exact->refresh()->media_path)->not->toBeNull();

    ($this->whatsapp)(FakeWhatsappCloudApi::returning(str_repeat('x', ProcessInboundMedia::DOCUMENT_MAX_BYTES + 1), 'application/pdf'));
    $big = Message::factory()->for($this->conversation)->document()->create();
    ProcessInboundMedia::dispatchSync($big->id);
    expect($big->refresh()->media_path)->toBeNull()
        ->and($big->body)->toBe(ProcessInboundMedia::DOCUMENT_UNSUPPORTED)
        ->and($big->meta['error'])->toBe(WhatsappMediaUnavailable::TOO_BIG);
});

it('gives up on permanent download failures', function () {
    ($this->whatsapp)(FakeWhatsappCloudApi::failing(permanent: true));
    $audio = Message::factory()->for($this->conversation)->audio()->create();
    $image = Message::factory()->for($this->conversation)->image()->create();

    ProcessInboundMedia::dispatchSync($audio->id);
    ProcessInboundMedia::dispatchSync($image->id);

    expect($audio->refresh()->body)->toBe(ProcessInboundMedia::TRANSCRIBE_FAILED)
        ->and($audio->transcriptionStatus())->toBe(Message::TRANSCRIPTION_FAILED)
        ->and($audio->meta['error'])->toBe('Media expired')
        ->and($image->refresh()->body)->toBe('[Imagem]')
        ->and($image->meta['error'])->toBe('Media expired')
        ->and($image->media_path)->toBeNull();
});

it('rethrows temporary failures so the queue retries', function () {
    ($this->whatsapp)(FakeWhatsappCloudApi::failing(permanent: false));
    $audio = Message::factory()->for($this->conversation)->audio()->create();

    // handle() directly: the sync queue would also call failed(), which is the final-failure path.
    expect(fn () => (new ProcessInboundMedia($audio->id))->handle(app(WhatsappCloudApi::class), app(SpeechToText::class)))
        ->toThrow(WhatsappMediaUnavailable::class);
    expect($audio->refresh()->body)->toBe('Transcrevendo…')
        ->and($audio->meta['error'] ?? null)->toBeNull();
});

it('marks the message when the job finally fails', function () {
    $audio = Message::factory()->for($this->conversation)->audio()->create();

    (new ProcessInboundMedia($audio->id))->failed(new WhatsappMediaUnavailable('HTTP 503'));

    expect($audio->refresh()->body)->toBe(ProcessInboundMedia::TRANSCRIBE_FAILED)
        ->and($audio->meta['error'])->toBe('HTTP 503');
});

it('is idempotent and ignores messages without media', function () {
    ($this->whatsapp)($fake = FakeWhatsappCloudApi::returning('OGGbytes', 'audio/ogg'));
    $done = Message::factory()->for($this->conversation)->audio()->stored('whatsapp/1/ja.ogg', 'audio/ogg')->create(['body' => 'Já transcrito']);
    $text = Message::factory()->for($this->conversation)->create();

    ProcessInboundMedia::dispatchSync($done->id);
    ProcessInboundMedia::dispatchSync($text->id);
    ProcessInboundMedia::dispatchSync(999999);

    expect($fake->requested)->toBe([])
        ->and($done->refresh()->body)->toBe('Já transcrito');
});

it('runs on the media queue with retries', function () {
    $job = new ProcessInboundMedia(1);

    expect($job->queue)->toBe('media')
        ->and($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([10, 60]);
});

it('tells the screens when the media is ready', function () {
    Event::fake([ConversationChanged::class]);
    $message = Message::factory()->for($this->conversation)->audio()->create();

    ProcessInboundMedia::dispatchSync($message->id);

    Event::assertDispatched(ConversationChanged::class, fn (ConversationChanged $event) => $event->conversationId === $this->conversation->id);
});

it('tells the screens when it gives up on the media', function () {
    ($this->whatsapp)(FakeWhatsappCloudApi::failing(permanent: true));
    $message = Message::factory()->for($this->conversation)->image()->create();
    Event::fake([ConversationChanged::class]);

    ProcessInboundMedia::dispatchSync($message->id);

    Event::assertDispatched(ConversationChanged::class, fn (ConversationChanged $event) => $event->conversationId === $this->conversation->id);
});

it('downloads with the bearer token of the company, read when the job runs', function () {
    app()->forgetInstance(WhatsappCloudApi::class);
    Http::fake([
        'graph.facebook.com/*' => Http::response(['url' => 'https://lookaside.test/arquivo-1', 'mime_type' => 'audio/ogg', 'file_size' => 5]),
        'lookaside.test/*' => Http::response('OGG12', 200, ['Content-Type' => 'audio/ogg']),
    ]);
    useWhatsappToken('tok-teste-123');

    $message = Message::factory()->for($this->conversation)->audio('media-1')->create();
    $job = new ProcessInboundMedia($message->id);

    // The token changes after the job exists: what leaves is what the company has when it runs.
    useWhatsappToken('tok-teste-novo');
    app()->call([$job, 'handle']);

    Http::assertSentCount(2);
    Http::assertNotSent(fn (Request $request): bool => ! $request->hasHeader('Authorization', 'Bearer tok-teste-novo'));

    expect($message->fresh()->media_path)->not->toBeNull()
        ->and(Storage::disk('s3')->get((string) $message->fresh()->media_path))->toBe('OGG12');
});
