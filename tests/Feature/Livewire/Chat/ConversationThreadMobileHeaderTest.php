<?php

use App\Livewire\Chat\ConversationThread;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
});

/**
 * The phone header markup: everything between its marker and the desktop header's.
 */
function mobileHeaderHtml(Conversation $conversation): string
{
    $html = Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])->html();
    $start = strpos($html, 'data-thread-header="mobile"');
    $end = strpos($html, 'data-thread-header="desktop"');

    expect($start)->not->toBeFalse()->and($end)->not->toBeFalse()->and($end)->toBeGreaterThan($start);

    return substr($html, (int) $start, (int) $end - (int) $start);
}

it('picks the primary action for each conversation state', function (Closure $make, string $expected) {
    $conversation = $make($this->me);

    $component = Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id]);

    expect($component->instance()->primaryActionName())->toBe($expected);
})->with([
    'with the AI' => [fn () => Conversation::factory()->for(Stage::factory()->handledByAi())->create(), 'takeOverAction'],
    'pending' => [fn () => Conversation::factory()->create(), 'acceptAction'],
    'active with an attendant' => [fn ($me) => Conversation::factory()->assignedTo($me)->create(), 'closeAction'],
    'closed' => [fn () => Conversation::factory()->closed()->create(), 'reopenAction'],
]);

it('has no primary action without a conversation', function () {
    expect(Livewire::test(ConversationThread::class, ['conversationId' => null])->instance()->primaryActionName())->toBeNull();
});

it('keeps every visible action reachable in the phone header of an active conversation', function () {
    $html = mobileHeaderHtml(Conversation::factory()->assignedTo($this->me)->create());

    expect($html)
        ->toContain('Fechar')
        ->toContain('Transferir')
        ->toContain('Retornar')
        ->toContain('Mover de etapa')
        ->toContain('data-chat-back')
        ->not->toContain('Aceitar')
        ->not->toContain('Reabrir');
});

it('leaves taking over to the bar under the messages while the AI holds the conversation', function () {
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    expect(mobileHeaderHtml($conversation))
        ->toContain('Mover de etapa')
        ->not->toContain('Iniciar atendimento')
        ->not->toContain('Fechar');

    $html = Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])->html();
    $afterHeaders = substr($html, (int) strpos($html, 'data-thread-header="desktop"'));

    expect($afterHeaders)->toContain('Com a '.config('services.n8n.ai_name'))
        ->and(substr_count($afterHeaders, 'Iniciar atendimento'))->toBeGreaterThanOrEqual(2);
});

it('repeats the whole contact name in the expanded details of the phone header', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    $conversation->contact->update(['name' => 'Maria Fernanda de Albuquerque Cavalcanti Vasconcelos']);

    $html = mobileHeaderHtml($conversation->refresh());
    $details = substr($html, (int) strpos($html, 'data-thread-details'));

    expect($details)->toContain('Maria Fernanda de Albuquerque Cavalcanti Vasconcelos')
        ->and($details)->toContain('break-words');
});

it('offers only reopening in the phone header of a closed conversation', function () {
    $html = mobileHeaderHtml(Conversation::factory()->closed()->create());

    expect($html)->toContain('Reabrir')->not->toContain('Mover de etapa')->not->toContain('Transferir');
});

it('shows the whole contact details in the phone header', function () {
    // Fixed names: a random one with an apostrophe would be HTML-escaped and never match.
    $this->me->update(['name' => 'Aliah Atendente']);
    $stage = Stage::factory()->create(['name' => 'COTACAO']);
    $conversation = Conversation::factory()->for($stage)->assignedTo($this->me)->create();
    $conversation->contact->update(['name' => 'Marina Duarte']);

    $html = mobileHeaderHtml($conversation->refresh());

    expect($html)
        ->toContain('Marina Duarte')
        ->toContain('COTACAO')
        ->toContain($conversation->contact->phone)
        ->toContain('Aliah Atendente');
});

it('gives the phone header and the history toggle touch-sized targets', function () {
    $contact = Contact::factory()->create();
    Conversation::factory()->for($contact)->closed()->create();
    $conversation = Conversation::factory()->for($contact)->assignedTo($this->me)->create();

    $html = Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])->html();
    $theme = file_get_contents(resource_path('css/filament/admin/theme.css'));

    expect($html)->toContain('lara-touch-actions')
        ->and($html)->toMatch('/wire:click="\$set\(\'historyOpen\', true\)"[^>]*min-h-11/')
        ->and($html)->toMatch('/href="tel:[^"]+"[^>]*min-h-11/')
        ->and($theme)->toContain('.lara-touch-actions');
});

it('opens the history from the phone header', function () {
    $contact = Contact::factory()->create();
    Conversation::factory()->for($contact)->closed()->create();
    $conversation = Conversation::factory()->for($contact)->assignedTo($this->me)->create();

    expect(mobileHeaderHtml($conversation))->toMatch('/wire:click="toggleHistory"[^>]*size-11/');
});

it('moves the number and the window into the phone details', function () {
    fakeWhatsapp();
    $number = WhatsappNumber::factory()->default()->create(['label' => 'Principal', 'phone' => '+5511999990100']);
    $conversation = Conversation::factory()->assignedTo($this->me)->withWindowOpen($number)->create();

    $html = mobileHeaderHtml($conversation);
    $details = substr($html, (int) strpos($html, 'data-thread-details'));

    expect($details)->toContain('+55 (11) 99999-0100')->toContain('Janela até');
});
