<?php

use App\Filament\Resources\QuickMessages\QuickMessageResource;
use App\Livewire\Chat\ConversationThread;
use App\Livewire\Simulator\SimulationThread;
use App\Models\Conversation;
use App\Models\QuickMessage;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    fakeWhatsapp();
    $this->number = WhatsappNumber::factory()->default()->create();
    $this->open = fn (): Conversation => Conversation::factory()->assignedTo($this->me)->withWindowOpen($this->number)->create();
    $this->html = fn (Conversation $conversation): string => Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])->html();
});

it('shows the bolt and the list panel in the full field', function () {
    $html = ($this->html)(($this->open)());

    expect($html)
        ->toContain('data-quick-toggle')
        ->toContain('aria-label="Mensagens rápidas"')
        ->toContain('data-quick-panel')
        ->toContain('data-quick-insert')
        ->toContain('data-quick-send')
        ->toContain('Buscar por título ou texto')
        ->toContain('Nenhuma mensagem encontrada')
        ->toContain('data-quick-empty')
        ->toContain('Nenhuma mensagem rápida cadastrada')
        ->toContain('Cadastrar')
        ->toContain(QuickMessageResource::getUrl('index'));
});

it('keeps the quick messages out of the page: the list is asked for when the bolt opens', function () {
    QuickMessage::factory()->create(['title' => 'Boas-vindas ao cliente', 'body' => 'Texto que so vem ao abrir']);

    expect(($this->html)(($this->open)()))
        ->toContain('loadQuickMessages')
        ->not->toContain('Boas-vindas ao cliente')
        ->not->toContain('Texto que so vem ao abrir');
});

it('has no bolt where there is no full field', function (Closure $make) {
    QuickMessage::factory()->create();

    expect(($this->html)($make($this->me, $this->number)))->not->toContain('data-quick-toggle');
})->with([
    'with the AI' => [fn () => Conversation::factory()->for(Stage::factory()->handledByAi())->create()],
    'outside the window' => [fn ($me, $number) => Conversation::factory()->assignedTo($me)->create(['whatsapp_number_id' => $number->id, 'last_inbound_at' => now()->subDays(2)])],
    'closed' => [fn () => Conversation::factory()->closed()->create()],
]);

it('has no bolt in the Simulator', function () {
    QuickMessage::factory()->create();
    $simulation = Simulation::factory()->create(['user_id' => $this->me->id]);

    expect(Livewire::test(SimulationThread::class, ['simulationId' => $simulation->id])->html())
        ->toContain('data-chat-composer')
        ->not->toContain('data-quick-toggle');
});

it('keeps the whole Alpine state of the field inside one attribute', function () {
    $html = ($this->html)(($this->open)());

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $form = (new DOMXPath($dom))->query('//form[@data-chat-composer]')->item(0);

    expect($form)->toBeInstanceOf(DOMElement::class);

    $state = $form->getAttribute('x-data');

    // A double quote inside the block would end the attribute early and break the whole field.
    expect($state)
        ->toStartWith('{')
        ->toEndWith('}')
        ->toContain('loadQuick()')
        ->toContain('sendQuick(item)')
        ->toContain('destroy()')
        ->and($form->hasAttribute('x-on:submit.prevent'))->toBeTrue();
});

it('draws the thumbnails of the list and downloads the images on Editar', function () {
    $html = ($this->html)(($this->open)());

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $state = (new DOMXPath($dom))->query('//form[@data-chat-composer]')->item(0)?->getAttribute('x-data') ?? '';

    expect($html)->toContain('data-quick-thumbs')
        ->and($state)->toContain('insertQuick(item)')
        ->toContain('fetch(')
        ->toContain('credentials: ')
        ->toContain(': uma imagem não foi carregada.');
});

it('keeps the field busy while the images of Editar are downloaded', function () {
    $html = ($this->html)(($this->open)());

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $state = (new DOMXPath($dom))->query('//form[@data-chat-composer]')->item(0)?->getAttribute('x-data') ?? '';

    // Enter right after Editar would otherwise send the text without the images.
    expect($state)
        ->toContain('quickLoading: false')
        ->toContain('return this.uploading || this.sending || this.starting || this.quickLoading')
        ->toContain('this.quickLoading = true')
        ->toMatch('/finally \{\s*this\.quickLoading = false/');
});

it('says so when the images of Editar cannot go to the field now', function () {
    $html = ($this->html)(($this->open)());

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $state = (new DOMXPath($dom))->query('//form[@data-chat-composer]')->item(0)?->getAttribute('x-data') ?? '';

    expect($state)
        ->toMatch('/if \(! this\.canAttach \|\| this\.recording \|\| this\.sending\) \{\s*this\.rejection = item\.title \+ \': as imagens não foram colocadas no campo agora\. Tente de novo\.\'/');
});
