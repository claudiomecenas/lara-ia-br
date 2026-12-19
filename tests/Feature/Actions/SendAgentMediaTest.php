<?php

use App\Actions\Atendimento\AcceptConversation;
use App\Actions\Atendimento\SendAgentMedia;
use App\Actions\Atendimento\TransferConversation;
use App\Enums\DeliveryStatus;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Services\Whatsapp\WhatsappCloudApi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');
    Queue::fake();
});

function deliverableConversation(User $user): Conversation
{
    fakeWhatsapp();
    WhatsappNumber::factory()->default()->create();

    return Conversation::factory()->assignedTo($user)->withWindowOpen()->create();
}

function pdfFile(string $name = 'orcamento.pdf', int $extra = 0): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, '%PDF-1.4 inventado'.str_repeat('a', $extra));
}

function voiceFile(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('voz.ogg', (string) file_get_contents(base_path('tests/Fixtures/voz.ogg')));
}

function expectRefusal(Conversation $conversation, User $user, array $files, string $message, ?string $caption = null): void
{
    expect(fn () => app(SendAgentMedia::class)->handle($conversation, $user, $files, $caption))
        ->toThrow(ConversationActionNotAllowed::class, $message);

    expect($conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0)
        ->and(Storage::disk('s3')->allFiles())->toBe([]);
}

it('stores a reduced jpeg and records an image message', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    $messages = app(SendAgentMedia::class)->handle($conversation, $user, [UploadedFile::fake()->image('carro.png', 3000, 2000)]);

    $message = $messages->sole();
    Storage::disk('s3')->assertExists($message->media_path);
    [$width, $height] = getimagesizefromstring(Storage::disk('s3')->get($message->media_path));
    expect($message->kind)->toBe(MessageKind::Image)
        ->and($message->media_mime)->toBe('image/jpeg')
        ->and(max($width, $height))->toBeLessThanOrEqual(1024)
        ->and($message->body)->toBe('[Imagem]')
        ->and($message->delivery_status)->toBe(DeliveryStatus::Pending);
});

it('records a pdf with its name', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    $message = app(SendAgentMedia::class)->handle($conversation, $user, [pdfFile()])->sole();

    Storage::disk('s3')->assertExists($message->media_path);
    expect($message->kind)->toBe(MessageKind::Document)
        ->and($message->body)->toBe('[Documento] orcamento.pdf')
        ->and($message->meta['filename'])->toBe('orcamento.pdf')
        ->and($message->media_mime)->toBe('application/pdf');
});

it('records a voice note', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    $message = app(SendAgentMedia::class)->handle($conversation, $user, [voiceFile()])->sole();

    Storage::disk('s3')->assertExists($message->media_path);
    expect($message->kind)->toBe(MessageKind::Audio)
        ->and($message->media_mime)->toBe('audio/ogg')
        ->and($message->body)->toBe('[Áudio]');
});

it('puts the caption on the first file only, in body and meta', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    $messages = app(SendAgentMedia::class)->handle($conversation, $user, [pdfFile('a.pdf'), pdfFile('b.pdf'), pdfFile('c.pdf')], 'segue o orçamento');

    expect($messages)->toHaveCount(3)
        ->and($messages[0]->body)->toBe('segue o orçamento')
        ->and($messages[0]->meta['caption'])->toBe('segue o orçamento')
        ->and($messages[1]->body)->toBe('[Documento] b.pdf')
        ->and($messages[1]->meta)->not->toHaveKey('caption')
        ->and($messages[2]->meta)->not->toHaveKey('caption')
        ->and($messages->pluck('meta.filename')->all())->toBe(['a.pdf', 'b.pdf', 'c.pdf']);
});

it('queues the first delivery with the rest in order', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    $ids = app(SendAgentMedia::class)->handle($conversation, $user, [pdfFile('a.pdf'), pdfFile('b.pdf'), pdfFile('c.pdf')])->pluck('id')->all();

    Queue::assertPushed(DeliverWhatsappMessage::class, 1);
    Queue::assertPushed(DeliverWhatsappMessage::class, fn (DeliverWhatsappMessage $job): bool => $job->messageId === $ids[0] && $job->then === [$ids[1], $ids[2]]);
});

it('accepts a pending conversation once', function () {
    $user = User::factory()->create(['name' => 'Aliah']);
    fakeWhatsapp();
    WhatsappNumber::factory()->default()->create();
    $conversation = Conversation::factory()->withWindowOpen()->create();

    app(SendAgentMedia::class)->handle($conversation, $user, [pdfFile('a.pdf'), pdfFile('b.pdf')]);

    expect($conversation->refresh()->assigned_user_id)->toBe($user->id)
        ->and($conversation->messages()->where('type', MessageType::Event)->pluck('body')->all())->toBe(['Aliah aceitou o atendimento']);
});

it("hands a colleague's conversation over once", function () {
    $aliah = User::factory()->create(['name' => 'Aliah']);
    $ingrid = User::factory()->create(['name' => 'Ingrid']);
    fakeWhatsapp();
    WhatsappNumber::factory()->default()->create();
    $conversation = Conversation::factory()->assignedTo($aliah)->withWindowOpen()->create();

    app(SendAgentMedia::class)->handle($conversation, $ingrid, [pdfFile('a.pdf'), pdfFile('b.pdf')]);

    expect($conversation->refresh()->assigned_user_id)->toBe($ingrid->id)
        ->and($conversation->messages()->where('type', MessageType::Event)->pluck('body')->all())
        ->toBe(['Atendimento transferido de Aliah para Ingrid']);
});

it('refuses a closed conversation', function () {
    $user = User::factory()->create();
    expectRefusal(Conversation::factory()->closed()->create(), $user, [pdfFile()], 'Esta conversa não aceita mensagens');
});

it('refuses outside the 24h window', function () {
    $user = User::factory()->create();
    fakeWhatsapp();
    WhatsappNumber::factory()->default()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create(['last_inbound_at' => now()->subHours(25)]);

    expectRefusal($conversation, $user, [pdfFile()], 'Fora da janela de 24 horas: envie uma mensagem de retomada');
});

it('refuses while no WhatsApp number is active', function () {
    $user = User::factory()->create();
    fakeWhatsapp();
    WhatsappNumber::factory()->default()->inactive()->create();
    $conversation = Conversation::factory()->assignedTo($user)->withWindowOpen()->create();

    expectRefusal($conversation, $user, [pdfFile()], 'Nenhum número do WhatsApp ativo: cadastre um em Números do WhatsApp');
});

it('refuses no files and more than ten', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    expectRefusal($conversation, $user, [], 'Envie de 1 a 10 arquivos por vez');
    expectRefusal($conversation, $user, array_map(fn (int $i) => pdfFile("a{$i}.pdf"), range(1, 11)), 'Envie de 1 a 10 arquivos por vez');
});

it('refuses a type outside the list', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    expectRefusal($conversation, $user, [UploadedFile::fake()->createWithContent('notas.txt', 'texto')], 'Tipo de arquivo não aceito: notas.txt. Envie JPG, PNG ou PDF');
});

it('detects the type from the content, not the extension', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    expectRefusal($conversation, $user, [UploadedFile::fake()->createWithContent('foto.jpg', 'isto não é uma imagem')], 'Tipo de arquivo não aceito: foto.jpg. Envie JPG, PNG ou PDF');
});

it('refuses an image GD cannot decode', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);
    $truncated = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".str_repeat("\x01", 40);

    expectRefusal($conversation, $user, [UploadedFile::fake()->createWithContent('quebrada.jpg', $truncated)], 'Imagem não reconhecida: quebrada.jpg');
});

it('refuses a voice note together with other files', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    expectRefusal($conversation, $user, [voiceFile(), UploadedFile::fake()->image('carro.png')], 'Envie o áudio sozinho');
});

it('refuses a pdf above 10 MB', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    expectRefusal($conversation, $user, [pdfFile('grande.pdf', 10 * 1024 * 1024 + 1 - strlen('%PDF-1.4 inventado'))], 'grande.pdf passa de 10 MB');
});

it('refuses a caption above 1024 characters', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    expectRefusal($conversation, $user, [pdfFile()], 'O texto junto do arquivo pode ter no máximo 1024 caracteres', str_repeat('a', 1025));
});

it('records without delivery in a simulation and without a token', function () {
    $user = User::factory()->create();
    $simulation = Conversation::factory()->assignedTo($user)->create(['is_simulation' => true]);
    $plain = Conversation::factory()->assignedTo($user)->create();

    $a = app(SendAgentMedia::class)->handle($simulation, $user, [pdfFile()])->sole();
    $b = app(SendAgentMedia::class)->handle($plain, $user, [pdfFile()])->sole();

    expect($a->delivery_status)->toBeNull()->and($b->delivery_status)->toBeNull();
    Queue::assertNothingPushed();
});

it('rolls back and removes what was stored when S3 does not take a file', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);
    $disk = Storage::disk('s3');
    $calls = 0;
    $flaky = Mockery::mock($disk)->makePartial();
    $flaky->shouldReceive('put')->andReturnUsing(function (string $path, string $contents) use ($disk, &$calls): bool {
        return ++$calls === 1 ? $disk->put($path, $contents) : false;
    });
    Storage::set('s3', $flaky);

    expectRefusal($conversation, $user, [pdfFile('a.pdf'), pdfFile('b.pdf')], 'Não foi possível guardar o arquivo; tente de novo');
    expect($calls)->toBe(2);
});

it('refuses a picture above 40 megapixels before decoding it', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);
    $header = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 10000, 5000)."\x08\x02\x00\x00\x00".pack('N', 0);

    expectRefusal($conversation, $user, [UploadedFile::fake()->createWithContent('panorama.png', $header)], 'Foto muito grande: panorama.png. Envie uma foto de até 40 megapixels');
});

it('refuses an audio format WhatsApp voice notes do not take, pointing to the microphone', function (string $name, string $content) {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    expectRefusal($conversation, $user, [UploadedFile::fake()->createWithContent($name, $content)], 'Formato de áudio não aceito. Grave de novo pelo microfone');
})->with([
    'mp3' => ['voz.mp3', "ID3\x03\x00\x00\x00\x00\x00\x0a".str_repeat("\x00", 10)."\xFF\xFB\x90\x64".str_repeat("\x00", 400)],
    'wav' => ['voz.wav', "RIFF\x24\x00\x00\x00WAVEfmt ".str_repeat("\x00", 40)],
    'ogg video' => ['voz.ogg', substr((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/voz.ogg'), 0, 28)."\x80theora".substr((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/voz.ogg'), 35)],
]);

it('accepts a voice note detected as application/ogg and stores it as audio/ogg', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);
    $action = new class(app(AcceptConversation::class), app(TransferConversation::class), app(WhatsappCloudApi::class)) extends SendAgentMedia
    {
        protected function detectMime(UploadedFile $file): ?string
        {
            return 'application/ogg';
        }
    };

    $message = $action->handle($conversation, $user, [voiceFile()])->sole();

    Storage::disk('s3')->assertExists($message->media_path);
    expect($message->kind)->toBe(MessageKind::Audio)
        ->and($message->media_mime)->toBe('audio/ogg')
        ->and($message->media_path)->toEndWith('.ogg');
});

function storedJpeg(string $name = 'ponto.jpg'): array
{
    $file = UploadedFile::fake()->image($name, 1200, 800);

    return ['name' => $name, 'binary' => (string) file_get_contents($file->getRealPath())];
}

it('sends files read from the disk like uploaded ones', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    $messages = app(SendAgentMedia::class)->handleStored($conversation, $user, [storedJpeg('a.jpg'), storedJpeg('b.jpg')], 'Ponto de encontro na saída');

    expect($messages)->toHaveCount(2)
        ->and($messages->pluck('kind')->all())->toBe([MessageKind::Image, MessageKind::Image])
        ->and($messages[0]->body)->toBe('Ponto de encontro na saída')
        ->and($messages[0]->meta['caption'])->toBe('Ponto de encontro na saída')
        ->and($messages[1]->body)->toBe('[Imagem]');

    foreach ($messages as $message) {
        expect($message->media_path)->toStartWith("whatsapp/{$conversation->id}/");
        Storage::disk('s3')->assertExists($message->media_path);
    }

    Queue::assertPushed(DeliverWhatsappMessage::class, 1);
    Queue::assertPushed(DeliverWhatsappMessage::class, fn ($job) => $job->messageId === $messages[0]->id && $job->then === [$messages[1]->id]);
});

it('applies the same refusals to stored files', function (array $files, ?string $caption, string $message) {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    expect(fn () => app(SendAgentMedia::class)->handleStored($conversation, $user, $files, $caption))
        ->toThrow(ConversationActionNotAllowed::class, $message);

    expect($conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0)
        ->and(Storage::disk('s3')->allFiles())->toBe([]);
})->with(function () {
    $header = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 10000, 5000)."\x08\x02\x00\x00\x00".pack('N', 0);

    return [
        'plain text' => [[['name' => 'x.jpg', 'binary' => 'só texto']], null, 'Tipo de arquivo não aceito: x.jpg. Envie JPG, PNG ou PDF'],
        'long caption' => [[storedJpeg()], str_repeat('a', 1025), 'O texto junto do arquivo pode ter no máximo 1024 caracteres'],
        'eleven files' => [array_fill(0, 11, storedJpeg()), null, 'Envie de 1 a 10 arquivos por vez'],
        'no files' => [[], null, 'Envie de 1 a 10 arquivos por vez'],
        '40 megapixels' => [[['name' => 'panorama.png', 'binary' => $header]], null, 'Foto muito grande: panorama.png. Envie uma foto de até 40 megapixels'],
    ];
});

it('detects the type from the content of a stored file', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    $message = app(SendAgentMedia::class)->handleStored($conversation, $user, [['name' => 'ponto.jpg', 'binary' => '%PDF-1.4 inventado']])->sole();

    expect($message->kind)->toBe(MessageKind::Document);
});

it('leaves no file behind when a stored send fails on the second file', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);
    $disk = Storage::disk('s3');
    $written = [];
    $flaky = Mockery::mock($disk)->makePartial();
    $flaky->shouldReceive('put')->andReturnUsing(function (string $path, string $contents) use ($disk, &$written): bool {
        $written[] = $path;

        return count($written) === 1 ? $disk->put($path, $contents) : false;
    });
    Storage::set('s3', $flaky);

    expect(fn () => app(SendAgentMedia::class)->handleStored($conversation, $user, [storedJpeg('a.jpg'), storedJpeg('b.jpg')]))
        ->toThrow(ConversationActionNotAllowed::class, 'Não foi possível guardar o arquivo; tente de novo');

    expect($written)->toHaveCount(2)
        ->and($disk->exists($written[0]))->toBeFalse()
        ->and($disk->allFiles('whatsapp'))->toBe([])
        ->and($conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
});

it('quotes on the first message only', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);
    $quoted = Message::factory()->withWamid('wamid.quoted')->create(['conversation_id' => $conversation->id]);

    $messages = app(SendAgentMedia::class)->handle($conversation, $user, [pdfFile('a.pdf'), pdfFile('b.pdf'), pdfFile('c.pdf')], null, $quoted->id);

    expect($messages->pluck('reply_to_message_id')->all())->toBe([$quoted->id, null, null]);
});

it('quotes with a voice note', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);
    $quoted = Message::factory()->withWamid('wamid.quoted')->create(['conversation_id' => $conversation->id]);

    $message = app(SendAgentMedia::class)->handle($conversation, $user, [voiceFile()], null, $quoted->id)->sole();

    expect($message->reply_to_message_id)->toBe($quoted->id);
});

it('refuses an unquotable target leaving no message and no file', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);
    $note = Message::factory()->note()->withWamid('wamid.note')->create(['conversation_id' => $conversation->id]);

    expect(fn () => app(SendAgentMedia::class)->handle($conversation, $user, [pdfFile()], null, $note->id))
        ->toThrow(ConversationActionNotAllowed::class, 'Não é possível responder a esta mensagem.');

    expect($conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0)
        ->and(Storage::disk('s3')->allFiles())->toBe([]);
});

it('never quotes a stored send', function () {
    $user = User::factory()->create();
    $conversation = deliverableConversation($user);

    $message = app(SendAgentMedia::class)->handleStored($conversation, $user, [storedJpeg()])->sole();

    expect($message->reply_to_message_id)->toBeNull();
});
