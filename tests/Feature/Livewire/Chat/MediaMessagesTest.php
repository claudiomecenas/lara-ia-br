<?php

use App\Enums\DeliveryStatus;
use App\Enums\MessageKind;
use App\Jobs\ProcessInboundMedia;
use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    Storage::fake('s3')->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expiration, array $options): string => "https://s3.test/{$path}",
    );
    $this->conversation = Conversation::factory()->assignedTo($this->me)->create();
    $this->thread = fn () => Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id]);
});

it('shows an audio still being transcribed without a player', function () {
    Message::factory()->for($this->conversation)->audio()->create();

    ($this->thread)()
        ->assertSee('Transcrevendo…')
        ->assertDontSeeHtml('<audio');
});

it('shows the player and the transcript of a stored audio', function () {
    $message = Message::factory()->for($this->conversation)->audio()->stored('whatsapp/1/voz.ogg', 'audio/ogg')->create([
        'body' => 'Quero um transfer para Guarulhos.',
        'meta' => ['media_id' => 'media-1', 'mime' => 'audio/ogg', 'transcription' => Message::TRANSCRIPTION_DONE],
    ]);

    ($this->thread)()
        ->assertSeeHtml('<audio')
        ->assertSeeHtml('src="'.route('media.show', $message).'"')
        ->assertSeeHtml('aria-label="Ouvir"')
        ->assertSeeHtml('x-on:click="toggle()"')
        ->assertDontSeeHtml('<audio controls')
        ->assertSee('Quero um transfer para Guarulhos.');
});

it('shows a failed transcription in italics with the player', function () {
    Message::factory()->for($this->conversation)->audio()->stored('whatsapp/1/voz.ogg', 'audio/ogg')->create([
        'body' => ProcessInboundMedia::TRANSCRIBE_FAILED,
        'meta' => ['media_id' => 'media-1', 'mime' => 'audio/ogg', 'transcription' => Message::TRANSCRIPTION_FAILED],
    ]);

    ($this->thread)()
        ->assertSeeHtml('<audio')
        ->assertSee(ProcessInboundMedia::TRANSCRIBE_FAILED)
        ->assertSeeHtml('italic');
});

it('shows an image with its caption once stored, and a notice before', function () {
    $image = Message::factory()->for($this->conversation)->image('img-1', 'Minhas malas')->stored('whatsapp/1/foto.jpg', 'image/jpeg')->create();
    Message::factory()->for($this->conversation)->image('img-2')->create();

    ($this->thread)()
        ->assertSeeHtml('<img')
        ->assertSeeHtml('src="'.route('media.show', $image).'"')
        ->assertSee('Minhas malas')
        ->assertSee('[Imagem] · recebendo…');
});

it('tells when an image could not be downloaded', function () {
    Message::factory()->for($this->conversation)->image('img-3')->create(['meta' => ['media_id' => 'img-3', 'mime' => 'image/jpeg', 'caption' => null, 'error' => 'Media expired']]);

    ($this->thread)()->assertSee('[Imagem] · não foi possível baixar')->assertDontSeeHtml('<img src=');
});

it('shows a stored document as a link with its filename', function () {
    $document = Message::factory()->for($this->conversation)->document('doc-1', 'passagem.pdf')->stored('whatsapp/1/doc.pdf', 'application/pdf')->create();
    Message::factory()->for($this->conversation)->document('doc-2', 'contrato.pdf')->create();

    ($this->thread)()
        ->assertSeeHtml('href="'.route('media.show', $document).'"')
        ->assertSee('passagem.pdf')
        ->assertSee('contrato.pdf · recebendo…');
});

it('keeps rendering plain text, location and unsupported messages as text', function () {
    Message::factory()->for($this->conversation)->create(['body' => 'Texto simples']);
    Message::factory()->for($this->conversation)->create(['kind' => MessageKind::Location, 'body' => 'Localização: Hotel (-23.5, -46.6)']);

    ($this->thread)()->assertSee('Texto simples')->assertSee('Localização: Hotel (-23.5, -46.6)');
});

it('keeps the same audio src across polls so the player does not restart', function () {
    Message::factory()->for($this->conversation)->audio()->stored('whatsapp/1/voz.ogg', 'audio/ogg')->create();
    $audioSrc = function (string $html): string {
        preg_match('/<audio[^>]*src="([^"]+)"/', $html, $matches);

        return $matches[1] ?? '';
    };

    $thread = ($this->thread)();
    $first = $audioSrc($thread->html());
    $this->travel(1)->minutes();
    $second = $audioSrc($thread->call('refreshThread')->html());

    expect($first)->not->toBe('')->and($second)->toBe($first)->and($first)->not->toContain('s3.test');
});

it('escapes a hostile caption', function () {
    Message::factory()->for($this->conversation)->image('img-9', '<script>alert(1)</script>')->stored('whatsapp/1/foto.jpg', 'image/jpeg')->create();

    ($this->thread)()
        ->assertDontSeeHtml('<script>alert(1)</script>')
        ->assertSeeHtml('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('shows a team image with its caption and delivery marks', function () {
    $message = Message::factory()->for($this->conversation)->outbound($this->me)->stored('whatsapp/1/equipe.jpg', 'image/jpeg')->create([
        'kind' => MessageKind::Image,
        'body' => 'Segue o ponto de encontro',
        'delivery_status' => DeliveryStatus::Sent,
        'meta' => ['caption' => 'Segue o ponto de encontro'],
    ]);

    ($this->thread)()
        ->assertSeeHtml('alt="Imagem enviada pela equipe"')
        ->assertSeeHtml('src="'.route('media.show', $message).'"')
        ->assertSee('Segue o ponto de encontro')
        ->assertSeeHtml('data-delivery="sent"')
        ->assertDontSee('[Imagem]')
        ->assertDontSee('recebendo');
});

it('shows a team image without a caption and without the placeholder text', function () {
    Message::factory()->for($this->conversation)->outbound($this->me)->stored('whatsapp/1/equipe.jpg', 'image/jpeg')->create([
        'kind' => MessageKind::Image,
        'body' => '[Imagem]',
        'delivery_status' => DeliveryStatus::Pending,
    ]);

    ($this->thread)()->assertSeeHtml('alt="Imagem enviada pela equipe"')->assertDontSee('[Imagem]');
});

it('shows a team pdf by its name', function () {
    $message = Message::factory()->for($this->conversation)->outbound($this->me)->stored('whatsapp/1/equipe.pdf', 'application/pdf')->create([
        'kind' => MessageKind::Document,
        'body' => '[Documento] orcamento.pdf',
        'delivery_status' => DeliveryStatus::Sent,
        'meta' => ['filename' => 'orcamento.pdf'],
    ]);

    ($this->thread)()
        ->assertSeeHtml('href="'.route('media.show', $message).'"')
        ->assertSee('orcamento.pdf')
        ->assertDontSee('[Documento]');
});

it('shows a team voice note without a transcription line', function () {
    Message::factory()->for($this->conversation)->outbound($this->me)->stored('whatsapp/1/equipe.ogg', 'audio/ogg')->create([
        'kind' => MessageKind::Audio,
        'body' => '[Áudio]',
        'delivery_status' => DeliveryStatus::Sent,
    ]);

    ($this->thread)()
        ->assertSeeHtml('<audio')
        ->assertSeeHtml('aria-label="Ouvir"')
        ->assertDontSee('[Áudio]');
});

it('keeps team text messages as text', function () {
    Message::factory()->for($this->conversation)->outbound($this->me)->create(['body' => 'Bom dia!', 'delivery_status' => DeliveryStatus::Sent]);

    ($this->thread)()->assertSee('Bom dia!');
});
