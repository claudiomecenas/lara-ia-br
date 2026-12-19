<?php

use App\Enums\MessageType;
use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->conversation = Conversation::factory()->assignedTo($this->me)->create();
    $this->html = fn (): string => Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])->html();
    $this->messagesArea = function (): string {
        $html = ($this->html)();

        $start = (int) strpos($html, 'x-ref="messages"');
        $end = strpos($html, '<form', $start);

        return substr($html, $start, $end === false ? null : $end - $start);
    };
});

it('shows the author name once per sequence', function () {
    foreach (['17:00', '17:01'] as $time) {
        Message::factory()->for($this->conversation)->create([
            'type' => MessageType::Outbound,
            'sender_name' => 'Felipe Teste',
            'created_at' => CarbonImmutable::parse("2026-11-20 {$time}:00"),
        ]);
    }

    $area = ($this->messagesArea)();

    expect(substr_count($area, 'data-group-start'))->toBe(1)
        ->and(substr_count($area, 'Felipe Teste'))->toBe(1);
});

it('keeps long unbroken text inside the bubble', function () {
    Message::factory()->for($this->conversation)->create(['body' => str_repeat('a', 300)]);

    expect(($this->messagesArea)())->toContain('[overflow-wrap:anywhere]');
});

it('draws the three note looks in light tones', function () {
    Message::factory()->for($this->conversation)->note()->create(['sender_name' => 'Aliah', 'meta' => ['note' => Message::NOTE_TEAM]]);
    Message::factory()->for($this->conversation)->note()->create(['sender_name' => 'Aliah', 'meta' => ['note' => Message::NOTE_TRANSFER]]);
    Message::factory()->for($this->conversation)->note()->create(['sender_name' => 'Bela']);

    $area = ($this->messagesArea)();

    expect($area)
        ->toContain('data-note="team"')
        ->toContain('data-note="transfer"')
        ->toContain('data-note="ai"')
        ->toContain('bg-yellow-50')
        ->toContain('dark:bg-yellow-950/40')
        ->not->toContain('bg-yellow-300');
});

it('has no number bar any more and shows the window chip in the header', function () {
    fakeWhatsapp();
    $number = WhatsappNumber::factory()->default()->create(['label' => 'Principal', 'phone' => '+5511999990100']);
    $open = Conversation::factory()->assignedTo($this->me)->withWindowOpen($number)->create();
    $closed = Conversation::factory()->assignedTo($this->me)->withWindowOpen($number)->create(['last_inbound_at' => now()->subHours(30)]);

    $html = fn (Conversation $c): string => Livewire::test(ConversationThread::class, ['conversationId' => $c->id])->html();

    expect($html($open))->not->toContain('data-whatsapp-bar')->toContain('data-window-chip="open"')->toContain('Janela até')
        ->and($html($closed))->toContain('data-window-chip="closed"')->toContain('Fora da janela de 24 h');
});

it('keeps the desktop header on one line with dark variants', function () {
    $html = ($this->html)();
    $start = (int) strpos($html, 'data-thread-header="desktop"');
    $header = substr($html, $start, (int) strpos($html, '</header>', $start) - $start);

    expect($header)->toContain('truncate')->toContain('min-w-0')->toContain('whitespace-nowrap')->toContain('dark:');
});

it('tells about a colleague only by name outside the window', function () {
    fakeWhatsapp();
    $number = WhatsappNumber::factory()->default()->create();
    $colleague = User::factory()->create(['name' => 'Aliah']);
    $conversation = Conversation::factory()->assignedTo($colleague)->withWindowOpen($number)->create(['last_inbound_at' => now()->subHours(30)]);

    Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])
        ->assertSee('Conversa de Aliah')
        ->assertDontSee('ao responder, passa para você');
});

it('shows the AI failure as a short badge with the long text on hover', function () {
    CarbonImmutable::setTestNow('2026-11-23 14:00:00');
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create([
        'awaiting_reply_since' => '2026-11-23 13:20:00',
        'ai_reply_failed_at' => '2026-11-23 13:26:00',
    ]);

    Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])
        ->assertSee('Sem resposta desde 10h20')
        ->assertSeeHtml('title="A '.config('services.n8n.ai_name').' não respondeu desde 10h20"');

    CarbonImmutable::setTestNow();
});

it('keeps the second header line inside its column when the number chip shows', function () {
    fakeWhatsapp();
    $number = WhatsappNumber::factory()->default()->create(['label' => 'Principal', 'phone' => '+5511999990100']);
    WhatsappNumber::factory()->create(['label' => 'Campanhas', 'phone' => '+5511999990200']);
    $conversation = Conversation::factory()->assignedTo($this->me)->withWindowOpen($number)->create();

    $html = Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])->html();
    $start = (int) strpos($html, 'data-thread-header="desktop"');
    $header = substr($html, $start, (int) strpos($html, '</header>', $start) - $start);

    // The line clips instead of running under the actions; the dropdown around the chip may shrink; the
    // attendant keeps a readable width; the number's phone is the first thing to go on narrow columns.
    expect($header)->toMatch('/data-header-meta[^>]*overflow-hidden/')
        ->toMatch('/class="[^"]*fi-dropdown[^"]*min-w-0/')
        ->toMatch('/data-header-assignee[^>]*shrink-0/')
        ->toContain('max-xl:hidden');
});

it('gives the reply bar buttons touch-sized targets on phones', function () {
    fakeWhatsapp();
    $number = WhatsappNumber::factory()->default()->create();
    WhatsappTemplate::factory()->for($number, 'number')->create();
    $closed = Conversation::factory()->assignedTo($this->me)->withWindowOpen($number)->create(['last_inbound_at' => now()->subHours(30)]);

    $html = Livewire::test(ConversationThread::class, ['conversationId' => $closed->id])->html();
    $context = substr($html, (int) strpos($html, 'data-composer-context'), 4000);

    expect($context)->toContain('lara-touch-actions');
});

it('only opens the history from the pill, never closes it', function () {
    $contact = $this->conversation->contact;
    Conversation::factory()->for($contact)->closed()->openedAt(now()->subDays(5))->create();
    $this->conversation->update(['opened_at' => now()]);

    $html = Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])->html();

    expect($html)->toMatch('/<button[^>]*wire:click="\$set\(\'historyOpen\', true\)"[^>]*data-history-pill/');
});
