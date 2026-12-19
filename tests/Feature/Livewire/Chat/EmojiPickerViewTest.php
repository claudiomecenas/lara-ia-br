<?php

use App\Livewire\Chat\ConversationThread;
use App\Livewire\Simulator\SimulationThread;
use App\Models\Conversation;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    fakeWhatsapp();
    $this->number = WhatsappNumber::factory()->default()->create();
    $this->open = fn (): Conversation => Conversation::factory()->assignedTo($this->me)->withWindowOpen($this->number)->create();
    $this->withAi = fn (): Conversation => Conversation::factory()->for(Stage::factory()->handledByAi())->create();
    $this->outsideWindow = fn (): Conversation => Conversation::factory()->assignedTo($this->me)->create(['whatsapp_number_id' => $this->number->id, 'last_inbound_at' => now()->subDays(2)]);
    $this->html = fn (Conversation $conversation): string => Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])->html();
    $this->tag = function (string $html, string $marker): DOMElement {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $node = (new DOMXPath($dom))->query('//*[@'.$marker.']')->item(0);

        expect($node)->toBeInstanceOf(DOMElement::class);

        return $node;
    };
});

it('shows the smiley and the emoji panel in the full field', function () {
    expect(($this->html)(($this->open)()))
        ->toContain('data-chat-composer')
        ->toContain('data-emoji-toggle')
        ->toContain('aria-label="Emojis"')
        ->toContain('data-emoji-panel')
        ->toContain('data-emoji-recents')
        ->toContain('Recentes');
});

it('shows the smiley in the notes-only field', function (string $which) {
    expect(($this->html)(($this->{$which})()))
        ->toContain('data-note-only')
        ->toContain('data-emoji-toggle');
})->with(['withAi', 'outsideWindow']);

it('has no smiley in a closed conversation', function () {
    expect(($this->html)(Conversation::factory()->closed()->create()))->not->toContain('data-emoji-toggle');
});

it('has no smiley in the Simulator', function () {
    $simulation = Simulation::factory()->create(['user_id' => $this->me->id]);

    expect(Livewire::test(SimulationThread::class, ['simulationId' => $simulation->id])->html())
        ->toContain('data-chat-composer')
        ->not->toContain('data-emoji-toggle');
});

it('keeps the smiley off the phone', function (string $marker) {
    $classes = explode(' ', ($this->tag)(($this->html)(($this->open)()), $marker)->getAttribute('class'));

    expect($classes)->toContain('hidden')->toContain('lg:flex');
})->with(['data-emoji-toggle', 'data-emoji-panel']);

it('hides the smiley while an audio is recorded, only where audio is recorded', function () {
    $full = ($this->tag)(($this->html)(($this->open)()), 'data-emoji-root');
    $notesOnly = ($this->tag)(($this->html)(($this->withAi)()), 'data-emoji-root');

    // The notes-only field has no recording in its Alpine state: naming it there would break the field.
    expect($full->ownerDocument->saveHTML($full))->toContain('recording')
        ->and($notesOnly->ownerDocument->saveHTML($notesOnly))->not->toContain('recording');
});

it('keeps the whole Alpine state of the emoji panel inside one attribute', function (string $which) {
    $state = ($this->tag)(($this->html)(($this->{$which})()), 'data-emoji-root')->getAttribute('x-data');

    // A double quote inside the block would end the attribute early and break the whole field.
    expect($state)
        ->toStartWith('{')
        ->toEndWith('}')
        ->toContain('toggleEmoji()')
        ->toContain('recordEmojiUse')
        ->toContain('closeEmoji()');
})->with(['open', 'withAi']);

it('keeps the state of the full field whole with the emoji panel in it', function () {
    $form = ($this->tag)(($this->html)(($this->open)()), 'data-chat-composer');

    expect($form->getAttribute('x-data'))->toStartWith('{')->toEndWith('}')->toContain('destroy()')
        ->and($form->hasAttribute('x-on:submit.prevent'))->toBeTrue();
});
