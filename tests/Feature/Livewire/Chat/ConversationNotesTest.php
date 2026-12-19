<?php

use App\Enums\MessageType;
use App\Filament\Pages\Chat;
use App\Jobs\DeliverWhatsappMessage;
use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    Queue::fake();
    $this->me = loginAsAttendant();
    $this->api = fakeWhatsapp();
    $this->number = WhatsappNumber::factory()->default()->create(['label' => 'Principal', 'phone' => '+5511999990100']);
    $this->conversation = Conversation::factory()->assignedTo($this->me)->withWindowOpen($this->number)->create();
    $this->thread = fn (?Conversation $conversation = null) => Livewire::test(ConversationThread::class, ['conversationId' => ($conversation ?? $this->conversation)->id]);
});

it('sending in note mode records a note and nothing leaves by WhatsApp', function () {
    ($this->thread)()
        ->set('noteMode', true)
        ->set('body', 'Cliente pediu nota fiscal')
        ->call('send')
        ->assertSet('noteMode', false)
        ->assertSet('body', '')
        ->assertSee('Cliente pediu nota fiscal');

    $note = $this->conversation->messages()->where('type', MessageType::Note)->sole();

    expect($note->body)->toBe('Cliente pediu nota fiscal')
        ->and($note->meta['note'])->toBe(Message::NOTE_TEAM)
        ->and($note->user_id)->toBe($this->me->id)
        ->and($this->conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
    Queue::assertNotPushed(DeliverWhatsappMessage::class);
});

it('sending out of note mode is a message to the client', function () {
    ($this->thread)()
        ->set('body', 'Seu motorista já está a caminho')
        ->call('send')
        ->assertSet('body', '');

    expect($this->conversation->messages()->where('type', MessageType::Outbound)->value('body'))->toBe('Seu motorista já está a caminho')
        ->and($this->conversation->messages()->where('type', MessageType::Note)->count())->toBe(0);
    Queue::assertPushed(DeliverWhatsappMessage::class);
});

it('opening another conversation turns note mode off', function () {
    $other = Conversation::factory()->assignedTo($this->me)->withWindowOpen($this->number)->create();

    ($this->thread)()->set('noteMode', true)->assertSeeHtml('data-note-mode="on"');

    // This relies on the Chat page keying the thread by conversation id (`thread-{id}`): the thread
    // has no switch of its own, so selecting another conversation mounts a fresh one, mode off.
    Livewire::test(Chat::class)
        ->call('selectConversation', $other->id)
        ->assertSet('conversationId', $other->id)
        ->assertSeeHtml('wire:key="thread-'.$other->id.'"');

    ($this->thread)($other)
        ->assertSet('noteMode', false)
        ->assertSeeHtml('data-note-mode="off"');
});

it('a conversation with the AI shows the notes-only field', function () {
    $ai = Conversation::factory()->for(Stage::factory()->handledByAi())->withWindowOpen($this->number)->create();

    ($this->thread)($ai)
        ->assertSeeHtml('data-note-mode="on"')
        ->assertSee('Orientação para a '.config('services.n8n.ai_name'))
        ->assertSee('— só a equipe vê')
        ->assertSeeHtml('data-note-tab="note"')
        ->assertDontSeeHtml('data-note-tab="reply"')
        ->assertDontSeeHtml('data-chat-composer')
        ->assertSee('Iniciar atendimento')
        ->set('body', 'Ofereça o carro executivo')
        ->call('send');

    expect($ai->messages()->where('type', MessageType::Note)->value('body'))->toBe('Ofereça o carro executivo')
        ->and($ai->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
    Queue::assertNotPushed(DeliverWhatsappMessage::class);
});

it('the notes-only field submits to the note path only', function () {
    $ai = Conversation::factory()->for(Stage::factory()->handledByAi())->withWindowOpen($this->number)->create();

    ($this->thread)($ai)->assertSeeHtml('wire:submit="sendNote"');
});

it('outside the 24-hour window the notes-only field sits under the notice', function () {
    WhatsappTemplate::factory()->for($this->number, 'number')->create();
    $this->conversation->update(['last_inbound_at' => now()->subHours(30)]);

    ($this->thread)()
        ->assertSee('Enviar retomada')
        ->assertSeeHtml('data-note-mode="on"')
        ->assertSee('Nota interna — só a equipe vê')
        ->assertSeeHtml('data-note-tab="reply"')
        ->assertSee('Fora da janela de 24 h: use Enviar retomada')
        ->set('body', 'Cliente vai ligar amanhã')
        ->call('send');

    expect($this->conversation->messages()->where('type', MessageType::Note)->value('body'))->toBe('Cliente vai ligar amanhã')
        ->and($this->conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
});

it('keeps a note typed in the notes-only field a note when the client writes meanwhile', function () {
    $this->conversation->update(['last_inbound_at' => now()->subHours(30)]);
    $component = ($this->thread)()->assertSeeHtml('data-note-mode="on"');

    // The client writes: the window opens again before the attendant presses send.
    $this->conversation->update(['last_inbound_at' => now()]);

    $component->set('body', 'Só para a equipe')->call('send');

    expect($this->conversation->messages()->where('type', MessageType::Note)->value('body'))->toBe('Só para a equipe')
        ->and($this->conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
    Queue::assertNotPushed(DeliverWhatsappMessage::class);
});

it('keeps the text a note when someone takes over the conversation while a note is being written', function () {
    $ai = Conversation::factory()->for(Stage::factory()->handledByAi())->withWindowOpen($this->number)->create();
    $component = ($this->thread)($ai);

    $ai->update(['stage_id' => Stage::factory()->create()->id, 'assigned_user_id' => $this->me->id]);

    $component->set('body', 'Orientação pela metade')
        ->call('refreshThread')
        ->assertSet('noteMode', true)
        ->assertSeeHtml('data-note-tab="reply"')
        ->assertSeeHtml('data-note-mode="on"')
        ->call('send');

    expect($ai->messages()->where('type', MessageType::Note)->value('body'))->toBe('Orientação pela metade')
        ->and($ai->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
});

it('refuses once a reply that the window closing carried into the notes-only field', function () {
    $component = ($this->thread)()->set('body', 'Seu motorista chega às 10h');

    $this->travel(25)->hours();

    $component->call('refreshThread')
        ->assertNotified('Sua resposta não foi enviada ao cliente')
        ->assertSeeHtml('data-note-mode="on"')
        ->assertSet('body', 'Seu motorista chega às 10h');

    expect($this->conversation->messages()->count())->toBe(0);

    $component->call('send')
        ->assertNotified('Este texto foi escrito como resposta ao cliente. Envie de novo para gravar como nota interna.')
        ->assertSet('body', 'Seu motorista chega às 10h');

    expect($this->conversation->messages()->count())->toBe(0);

    $component->call('send')->assertSet('body', '');

    expect($this->conversation->messages()->where('type', MessageType::Note)->sole()->meta['note'])->toBe(Message::NOTE_TEAM)
        ->and($this->conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
    Queue::assertNotPushed(DeliverWhatsappMessage::class);
});

it('refuses once a reply carried into the notes-only field when the conversation goes back to the AI', function () {
    $component = ($this->thread)()->set('body', 'Seu motorista chega às 10h');

    $this->conversation->update(['stage_id' => Stage::factory()->handledByAi()->create()->id, 'assigned_user_id' => null]);

    $component->call('refreshThread')
        ->assertNotified('Sua resposta não foi enviada ao cliente')
        ->assertSee('Iniciar atendimento');

    expect($this->conversation->messages()->count())->toBe(0);

    $component->call('send')
        ->assertNotified('Este texto foi escrito como resposta ao cliente. Envie de novo para gravar como nota interna.');

    expect($this->conversation->messages()->count())->toBe(0);

    $component->call('send');

    expect($this->conversation->messages()->where('type', MessageType::Note)->count())->toBe(1)
        ->and($this->conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
    Queue::assertNotPushed(DeliverWhatsappMessage::class);
});

it('gives a carried reply back as a reply when the full field returns', function () {
    $component = ($this->thread)()->set('body', 'Seu motorista chega às 10h');

    $this->travel(25)->hours();
    $component->call('refreshThread')->assertSet('replyCarriedOver', true);

    // The client writes: the window opens again and the full field comes back.
    $this->conversation->update(['last_inbound_at' => now()]);

    $component->call('refreshThread')
        ->assertSet('noteMode', false)
        ->assertSet('replyCarriedOver', false)
        ->assertSet('body', 'Seu motorista chega às 10h')
        ->assertSeeHtml('data-note-mode="off"')
        ->call('send')
        ->assertSet('body', '');

    expect($this->conversation->messages()->where('type', MessageType::Outbound)->value('body'))->toBe('Seu motorista chega às 10h')
        ->and($this->conversation->messages()->where('type', MessageType::Note)->count())->toBe(0);
    Queue::assertPushed(DeliverWhatsappMessage::class);
});

it('records text typed in the notes-only field on the first send', function () {
    $this->conversation->update(['last_inbound_at' => now()->subHours(30)]);

    ($this->thread)()
        ->set('body', 'Cliente prefere ligação')
        ->call('refreshThread')
        ->call('send')
        ->assertNotNotified('Este texto foi escrito como resposta ao cliente. Envie de novo para gravar como nota interna.')
        ->assertSet('body', '');

    expect($this->conversation->messages()->where('type', MessageType::Note)->value('body'))->toBe('Cliente prefere ligação');
});

it('a writable conversation with the window open shows the reply and note tabs', function () {
    ($this->thread)()
        ->assertSeeHtml('data-note-tab="reply"')
        ->assertSeeHtml('data-note-tab="note"')
        ->assertSeeHtml('data-note-mode="off"')
        ->assertSeeHtml('data-chat-composer');
});

it('marks the active tab for screen readers', function () {
    $html = ($this->thread)()->html();

    expect($html)->toContain('role="tablist"')
        ->and($html)->toMatch('/data-note-tab="reply"[^>]*aria-selected="true"|aria-selected="true"[^>]*data-note-tab="reply"/');
});

it('closed and legacy conversations have no note field', function () {
    ($this->thread)(Conversation::factory()->closed()->create())
        ->assertDontSeeHtml('data-note-mode')
        ->assertDontSeeHtml('data-note-tab');

    Livewire::test(ConversationThread::class, ['conversationId' => Conversation::factory()->legacy()->create()->id])
        ->assertDontSeeHtml('data-note-mode')
        ->assertDontSeeHtml('data-note-tab');
});

it('a refused note becomes a notification', function () {
    ($this->thread)()
        ->set('noteMode', true)
        ->set('body', str_repeat('a', 2001))
        ->call('send')
        ->assertNotified('A nota passa de 2.000 caracteres')
        ->assertSet('noteMode', true);

    expect($this->conversation->messages()->count())->toBe(0);
});

it('does not send attachments nor a voice note while note mode is on', function () {
    ($this->thread)()
        ->set('noteMode', true)
        ->set('attachments', [UploadedFile::fake()->image('foto.jpg')])
        ->set('body', 'Legenda')
        ->call('sendAttachments')
        ->set('voice', UploadedFile::fake()->create('voz.ogg', 10, 'audio/ogg'))
        ->call('sendVoice')
        ->assertSet('voice', null);

    expect($this->conversation->messages()->count())->toBe(0);
    Queue::assertNothingPushed();
});
