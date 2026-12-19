<?php

use App\Actions\Atendimento\StartSimulation;
use App\Enums\MessageType;
use App\Enums\SimulationMode;
use App\Livewire\Chat\ConversationThread;
use App\Livewire\Legacy\LegacyThread;
use App\Livewire\Simulator\SimulationThread;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\N8n\N8nClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeLaraTransferClient;
use Tests\Support\FakeN8nClient;

beforeEach(function () {
    Queue::fake();
    Storage::fake('s3');
    $this->me = loginAsAttendant();
    fakeWhatsapp();
    $this->number = WhatsappNumber::factory()->default()->create(['label' => 'Principal', 'phone' => '+5511999990100']);
    $this->contact = Contact::factory()->create(['name' => 'Maria Souza']);
    $this->conversation = Conversation::factory()->for($this->contact)->assignedTo($this->me)->withWindowOpen($this->number)->create();
    $this->quoted = Message::factory()->for($this->conversation)->withWamid('wamid.cliente-1')->create(['body' => 'Vocês fazem transfer de Guarulhos?']);
    $this->thread = fn (?Conversation $conversation = null) => Livewire::test(ConversationThread::class, ['conversationId' => ($conversation ?? $this->conversation)->id]);
    $this->lastOutbound = fn () => Message::query()->where('conversation_id', $this->conversation->id)->where('type', MessageType::Outbound)->latest('id')->first();
});

it('sends the reply reference and clears it', function () {
    ($this->thread)()
        ->set('replyingToId', $this->quoted->id)
        ->set('body', 'Fazemos sim')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('replyingToId', null);

    expect(($this->lastOutbound)()->reply_to_message_id)->toBe($this->quoted->id);
});

it('sends files quoting the message and clears the reference', function () {
    ($this->thread)()
        ->set('replyingToId', $this->quoted->id)
        ->set('attachments', [UploadedFile::fake()->image('foto.png', 40, 40)])
        ->call('sendAttachments')
        ->assertHasNoErrors()
        ->assertSet('replyingToId', null);

    expect(($this->lastOutbound)()->reply_to_message_id)->toBe($this->quoted->id);
});

it('sends a voice note quoting the message and clears the reference', function () {
    ($this->thread)()
        ->set('replyingToId', $this->quoted->id)
        ->set('voice', UploadedFile::fake()->createWithContent('voz.ogg', file_get_contents(base_path('tests/Fixtures/voz.ogg'))))
        ->call('sendVoice')
        ->assertHasNoErrors()
        ->assertSet('replyingToId', null);

    expect(($this->lastOutbound)()->reply_to_message_id)->toBe($this->quoted->id);
});

it('clears the reference when a voice note does not even reach the Action', function () {
    // The validation throws out of sendVoice, the same path as an unexpected exception: the
    // reference is cleared in the finally, with the recording.
    ($this->thread)()
        ->set('replyingToId', $this->quoted->id)
        ->set('voice', UploadedFile::fake()->create('voz.txt', 1, 'text/plain'))
        ->call('sendVoice')
        ->assertHasErrors('voice')
        ->assertSet('replyingToId', null)
        ->assertSet('voice', null);

    expect(($this->lastOutbound)())->toBeNull();
});

it('refuses a message of another conversation, records nothing and clears the reference', function (string $method) {
    $other = Message::factory()->withWamid('wamid.outro-1')->create();
    $thread = ($this->thread)()->set('replyingToId', $other->id)->set('body', 'Fazemos sim');

    if ($method === 'sendAttachments') {
        $thread->set('attachments', [UploadedFile::fake()->image('foto.png', 40, 40)]);
    }

    if ($method === 'sendVoice') {
        $thread->set('voice', UploadedFile::fake()->createWithContent('voz.ogg', file_get_contents(base_path('tests/Fixtures/voz.ogg'))));
    }

    $thread->call($method)
        ->assertNotified('Não é possível responder a esta mensagem.')
        ->assertSet('replyingToId', null);

    expect(($this->lastOutbound)())->toBeNull();
})->with(['send', 'sendAttachments', 'sendVoice']);

it('never quotes in a note', function () {
    ($this->thread)()
        ->set('replyingToId', $this->quoted->id)
        ->set('noteMode', true)
        ->set('body', 'Cliente pediu desconto')
        ->call('send')
        ->assertHasNoErrors();

    $note = Message::query()->where('conversation_id', $this->conversation->id)->where('type', MessageType::Note)->sole();
    expect($note->reply_to_message_id)->toBeNull();
});

it('starts with no reply when another conversation is opened', function () {
    $other = Conversation::factory()->for(Contact::factory()->create())->assignedTo($this->me)->withWindowOpen($this->number)->create();

    ($this->thread)()->set('replyingToId', $this->quoted->id);

    // the page keys the thread by conversation: selecting another one mounts a fresh component
    ($this->thread)($other)->assertSet('replyingToId', null);
});

it('draws the quote inside the bubble with the author and the excerpt', function () {
    Message::factory()->for($this->conversation)->outbound($this->me)->create(['body' => 'Fazemos sim! Para qual data?', 'reply_to_message_id' => $this->quoted->id]);

    $html = ($this->thread)()->html();

    expect($html)
        ->toContain('data-reply-quote')
        ->toContain('data-reply-target="'.$this->quoted->id.'"')
        ->toContain('Maria Souza')
        ->toContain('Vocês fazem transfer de Guarulhos?')
        ->toContain('id="message-'.$this->quoted->id.'"');
});

it('escapes the quoted text in the bubble and in the reply button', function () {
    $quoted = Message::factory()->for($this->conversation)->withWamid('wamid.cliente-2')->create(['body' => '<script>alert(1)</script> "oi"']);
    Message::factory()->for($this->conversation)->outbound($this->me)->create(['body' => 'Resposta', 'reply_to_message_id' => $quoted->id]);

    $html = ($this->thread)()->html();

    expect($html)
        ->not->toContain('<script>alert(1)</script>')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->toContain('data-reply-excerpt="&lt;script&gt;alert(1)&lt;/script&gt; &quot;oi&quot;"');
});

it('offers the reply button only on messages that can be quoted', function () {
    $inbound = $this->quoted;
    $outbound = Message::factory()->for($this->conversation)->outbound($this->me)->withWamid('wamid.equipe-1')->create();
    $ai = Message::factory()->for($this->conversation)->ai()->withWamid('wamid.bela-1')->create();
    $note = Message::factory()->for($this->conversation)->note()->create();
    $event = Message::factory()->for($this->conversation)->event()->create();
    $noWamid = Message::factory()->for($this->conversation)->outbound($this->me)->create();

    $html = ($this->thread)()->html();

    foreach ([$inbound, $outbound, $ai] as $message) {
        expect($html)->toContain('data-reply-id="'.$message->id.'"');
    }

    foreach ([$note, $event, $noWamid] as $message) {
        expect($html)->not->toContain('data-reply-id="'.$message->id.'"');
    }

    expect($html)->toContain('aria-label="Responder"')
        ->toContain('data-reply-author="Maria Souza"')
        ->toContain('data-reply-preview')
        ->toContain('aria-label="Cancelar resposta"');
});

it('has no reply button where there is no full field', function (Closure $make) {
    $conversation = $make($this->me, $this->number);
    Message::factory()->for($conversation)->withWamid('wamid.sem-campo-1')->create();

    expect(($this->thread)($conversation)->html())
        ->not->toContain('data-reply-button')
        ->not->toContain('data-reply-preview');
})->with([
    'with the AI' => [fn ($me, $number) => Conversation::factory()->for(Stage::factory()->handledByAi())->withWindowOpen($number)->create()],
    'outside the window' => [fn ($me, $number) => Conversation::factory()->assignedTo($me)->create(['whatsapp_number_id' => $number->id, 'last_inbound_at' => now()->subDays(2)])],
    'closed' => [fn () => Conversation::factory()->closed()->create()],
]);

it('keeps the Alpine state of the field inside one attribute with the reply in it', function () {
    $html = ($this->thread)()->html();

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $form = (new DOMXPath($dom))->query('//form[@data-chat-composer]')->item(0);

    expect($form)->toBeInstanceOf(DOMElement::class);

    $state = $form->getAttribute('x-data');

    expect($state)->toStartWith('{')->toEndWith('}')
        ->toContain('startReply(')
        ->toContain('cancelReply()')
        ->toContain('$wire.replyingToId')
        ->and($form->getAttribute('x-on:chat-reply.window'))->toContain('startReply($event.detail)');
});

it('renders a bubble whose quote is not loaded without lazy loading it', function () {
    Message::factory()->for($this->conversation)->create(['body' => 'Respondendo', 'reply_to_message_id' => $this->quoted->id]);
    $message = Message::query()->where('body', 'Respondendo')->get()->sole();

    $html = view('livewire.chat.message', ['message' => $message])->render();

    expect($html)->toContain('Respondendo')->not->toContain('data-reply-quote')->not->toContain('data-reply-button');
});

it('opens the Simulator and the Legacy with a message that quotes another', function () {
    app()->instance(N8nClient::class, new FakeN8nClient);
    app()->instance(LaraTransferClient::class, new FakeLaraTransferClient);
    Stage::factory()->create(['name' => 'SDR', 'handled_by_ai' => true, 'position' => 0]);
    ClosingReason::factory()->create(['name' => 'Outro']);
    $simulation = app(StartSimulation::class)->handle($this->me, SimulationMode::New);
    $first = Message::factory()->create(['conversation_id' => $simulation->conversation_id, 'body' => 'Primeira do lead']);
    Message::factory()->create(['conversation_id' => $simulation->conversation_id, 'body' => 'Segunda do lead', 'reply_to_message_id' => $first->id]);

    expect(Livewire::test(SimulationThread::class, ['simulationId' => $simulation->id])->html())
        ->toContain('Segunda do lead')->not->toContain('data-reply-quote');

    loginAsManager();
    $legacy = Conversation::factory()->legacy()->for(Contact::factory())->create();
    $old = Message::factory()->for($legacy)->create(['body' => 'Antiga']);
    Message::factory()->for($legacy)->create(['body' => 'Citando a antiga', 'reply_to_message_id' => $old->id]);

    expect(Livewire::test(LegacyThread::class, ['conversationId' => $legacy->id])->html())
        ->toContain('Citando a antiga')->not->toContain('data-reply-quote');
});

it('lets Esc cancel the reply unless a layer that takes Esc is open, the history panel not being one', function () {
    $html = ($this->thread)()->html();

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $state = (new DOMXPath($dom))->query('//form[@data-chat-composer]')->item(0)?->getAttribute('x-data');

    expect($state)->toContain('replyLayerOpen()')
        ->toContain('[data-emoji-panel]')
        ->toContain('[data-merge-modal]')
        ->toContain('[data-profile-panel]')
        ->not->toContain('[data-history-panel]')
        ->toContain('.fi-modal-open');
});
