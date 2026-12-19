<?php

use App\Livewire\Chat\ConversationThread;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->contact = Contact::factory()->create();
    $this->noon = CarbonImmutable::parse('2026-10-15 12:00:00');
});

function previousConversation(Contact $contact, CarbonImmutable $openedAt, string $reason, string $summary, string $messageBody): Conversation
{
    $conversation = Conversation::factory()->for($contact)->closed()->openedAt($openedAt)->create([
        'closing_reason_id' => ClosingReason::query()->firstOrCreate(['name' => $reason], ['is_active' => true])->id,
        'summary' => $summary,
    ]);
    Message::factory()->for($conversation)->create(['body' => $messageBody]);

    return $conversation;
}

it('hides the history block when the contact has no previous conversation', function () {
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->assertDontSee('Histórico com este contato');
});

it('shows the last previous conversation in full and the two before it as summaries', function () {
    previousConversation($this->contact, $this->noon->subDays(40), 'Sem resposta', 'Resumo quatro', 'Mensagem quatro');
    previousConversation($this->contact, $this->noon->subDays(30), 'Preço', 'Resumo três', 'Mensagem três');
    previousConversation($this->contact, $this->noon->subDays(20), 'Duplicado', 'Resumo dois', 'Mensagem dois');
    previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->assertSee('Histórico com este contato (4 conversas anteriores)')
        ->call('toggleHistory')
        ->assertSee('Resumo um')->assertSee('Mensagem um')->assertSee('Contratou')
        ->assertSee('Resumo dois')->assertDontSee('Mensagem dois')
        ->assertSee('Resumo três')->assertDontSee('Mensagem três')
        ->assertDontSee('Resumo quatro')
        ->assertSee('Carregar mais');
});

it('expands a summarized conversation on demand', function () {
    previousConversation($this->contact, $this->noon->subDays(20), 'Preço', 'Resumo dois', 'Mensagem dois');
    previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();
    $second = Conversation::previousOf($current)->get()->last();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('toggleHistory')
        ->assertDontSee('Mensagem dois')
        ->call('expandPrevious', $second->id)
        ->assertSee('Mensagem dois')
        ->assertDontSee('Carregar mais');
});

it('loads two more summaries at a time until none remain', function () {
    foreach (range(1, 6) as $i) {
        previousConversation($this->contact, $this->noon->subDays(70 - $i * 10), 'Outro', "Resumo {$i}", "Mensagem {$i}");
    }
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('toggleHistory')
        ->assertSee('Resumo 6')->assertSee('Resumo 5')->assertSee('Resumo 4')->assertDontSee('Resumo 3')
        ->call('loadMorePrevious')
        ->assertSee('Resumo 3')->assertSee('Resumo 2')->assertDontSee('Resumo 1')
        ->assertSee('Carregar mais')
        ->call('loadMorePrevious')
        ->assertSee('Resumo 1')
        ->assertDontSee('Carregar mais');
});

it('shows the block on a closed conversation opened from Fechados', function () {
    previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo anterior', 'Mensagem anterior');
    $closed = Conversation::factory()->for($this->contact)->closed()->openedAt($this->noon)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $closed->id])
        ->assertSee('Histórico com este contato (1 conversa anterior)')
        ->call('toggleHistory')
        ->assertSee('Resumo anterior');
});

it('separates the history from the current conversation with a strong divider', function () {
    previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->assertSeeHtml('data-current-conversation-divider')
        ->assertSee('Conversa atual · aberta em 15/10/2026 às 09:00'); // noon UTC, shown in São Paulo time
});

it('shows no divider when there is no history', function () {
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->assertDontSeeHtml('data-current-conversation-divider');
});

it('renders previous conversations as archived cards with muted messages', function () {
    previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();
    Message::factory()->for($current)->create(['body' => 'Mensagem atual']);

    $html = Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('toggleHistory')
        ->html();

    expect($html)
        ->toContain('data-history-variant="previous"')
        ->and(substr_count($html, 'data-archived-message'))->toBe(1);
});

it('shows the JetSales legacy in the history as legacy cards, in opening order', function () {
    $stage = Stage::factory()->create(['name' => 'LOGISTICA']);
    $ingrid = User::factory()->create(['name' => 'Ingrid da Seu Transfer']);
    previousConversation($this->contact, $this->noon->subDays(20), 'Contratou', 'Resumo do Lara Atende', 'Mensagem do Lara Atende');
    $old = Conversation::factory()->legacy()->for($this->contact)->for($stage)->assignedTo($ingrid)
        ->openedAt($this->noon->subDays(400))->create(['closed_at' => $this->noon->subDays(399)]);
    Message::factory()->for($old)->create(['body' => 'Mensagem antiga do JetSales']);
    $recent = Conversation::factory()->legacy()->for($this->contact)->for($stage)
        ->openedAt($this->noon->subDays(5))->create(['closed_at' => $this->noon->subDays(4)]);
    Message::factory()->for($recent)->create(['body' => 'Mensagem recente do JetSales', 'type' => 'outbound', 'sender_name' => 'Vitória']);
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    $component = Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->assertSee('Histórico com este contato (3 conversas anteriores)')
        ->call('toggleHistory')
        ->assertSeeInOrder(['Mensagem recente do JetSales', 'Resumo do Lara Atende', 'LOGISTICA'])
        ->assertSee('Legado · JetSales')
        ->assertSee('Vitória')
        ->assertSee('Ingrid da Seu Transfer')
        ->assertDontSee('Mensagem antiga do JetSales')
        ->assertDontSee('Sem resumo');

    expect(substr_count($component->html(), 'data-history-variant="legacy"'))->toBe(2)
        ->and(substr_count($component->html(), 'data-history-variant="previous"'))->toBe(1);

    $component->call('expandPrevious', $old->id)->assertSee('Mensagem antiga do JetSales');
});

it('says a legacy ticket was still open in the JetSales and shows São Paulo time', function () {
    Conversation::factory()->legacy()->for($this->contact)
        ->openedAt(CarbonImmutable::parse('2026-10-01 02:30:00'))
        ->create(['closed_at' => CarbonImmutable::parse('2026-10-02 15:00:00'), 'jetsales_status' => 'open']);
    Conversation::factory()->legacy()->for($this->contact)
        ->openedAt(CarbonImmutable::parse('2026-09-01 12:00:00'))
        ->create(['closed_at' => CarbonImmutable::parse('2026-09-02 15:00:00'), 'jetsales_status' => 'closed']);
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('toggleHistory')
        ->assertSee('30/09/2026 23:30 → em aberto no JetSales')
        ->assertSee('01/09/2026 09:00 → 02/09/2026 12:00');
});

it('loads a long previous conversation in pages, newest messages first', function () {
    $legacy = Conversation::factory()->legacy()->for($this->contact)->openedAt($this->noon->subDays(30))->create();
    foreach (range(1, 120) as $number) {
        Message::factory()->for($legacy)->create([
            'body' => sprintf('Mensagem antiga %03d.', $number),
            'created_at' => $this->noon->subDays(30)->addMinutes($number),
        ]);
    }
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    $component = Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('toggleHistory')
        ->assertSee('Mensagem antiga 120.')
        ->assertSee('Mensagem antiga 071.')
        ->assertDontSee('Mensagem antiga 070.')
        ->assertSeeInOrder(['Mensagem antiga 071.', 'Mensagem antiga 120.'])
        ->assertSee('Carregar mensagens anteriores');

    expect($component->instance()->previousMessages[$legacy->id])->toHaveCount(ConversationThread::HISTORY_MESSAGES_PAGE);

    $component->call('loadOlderPrevious', $legacy->id)
        ->assertSee('Mensagem antiga 021.')
        ->assertDontSee('Mensagem antiga 020.')
        ->call('loadOlderPrevious', $legacy->id)
        ->assertSee('Mensagem antiga 001.')
        ->assertDontSee('Carregar mensagens anteriores');
});

it('orders the messages of a previous conversation by their date, not by insertion', function () {
    $legacy = Conversation::factory()->legacy()->for($this->contact)->openedAt($this->noon->subDays(30))->create();
    Message::factory()->for($legacy)->create(['body' => 'Chegou depois', 'created_at' => $this->noon->subDays(29)]);
    Message::factory()->for($legacy)->create(['body' => 'Chegou antes', 'created_at' => $this->noon->subDays(30)]);
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('toggleHistory')
        ->assertSeeInOrder(['Chegou antes', 'Chegou depois']);
});

it('ignores a request for older messages of a conversation outside the history', function () {
    $other = Conversation::factory()->legacy()->create();
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    $component = Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('loadOlderPrevious', $other->id);

    expect($component->instance()->previousMessageLimits)->toBe([]);
});

it('shows a legacy ticket without messages', function () {
    Conversation::factory()->legacy()->for($this->contact)->openedAt($this->noon->subDays(30))->create();
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('toggleHistory')
        ->assertSee('Legado · JetSales')
        ->assertSee('Sem mensagens')
        ->assertDontSee('Carregar mensagens anteriores');
});

it('keeps the three note looks in archived history messages', function () {
    $previous = previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    Message::factory()->for($previous)->note()->create(['body' => 'n1', 'sender_name' => 'Aliah', 'meta' => ['note' => Message::NOTE_TEAM]]);
    Message::factory()->for($previous)->note()->create(['body' => 'n2', 'sender_name' => 'Aliah', 'meta' => ['note' => Message::NOTE_TRANSFER]]);
    Message::factory()->for($previous)->note()->create(['body' => 'n3', 'sender_name' => 'Bela', 'meta' => null]);
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    $html = Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('toggleHistory')
        ->html();

    expect($html)
        ->toContain('data-note="team"')
        ->toContain('data-note="transfer"')
        ->toContain('data-note="ai"')
        ->toContain('border-l-yellow-400 dark:border-l-yellow-500')
        ->toContain('border-l-blue-400 dark:border-l-blue-500')
        ->toContain('border-l-amber-300 dark:border-l-amber-400')
        ->and(substr_count($html, 'data-archived-message'))->toBe(4);
});

it('opens the history beside the messages on desktop and in their place on phones', function () {
    previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    $html = Livewire::test(ConversationThread::class, ['conversationId' => $current->id])->call('toggleHistory')->html();
    $area = substr($html, (int) strpos($html, 'data-message-area'), 300);

    expect($html)->toContain('<aside data-history-panel')->toContain('xl:static')->toContain('Resumo um')
        ->and($area)->toContain('max-lg:hidden')->not->toMatch('/class="[^"]*(?<![:\\w-])hidden\\b/');
});

it('starts the stream with the history pill and the current conversation divider', function () {
    previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    $html = Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->assertSee('Ver 1 conversa anterior')
        ->assertSee('Conversa atual · aberta em 15/10/2026 às 09:00')
        ->html();
    $stream = substr($html, (int) strpos($html, 'x-ref="messages"'));

    expect($stream)->toContain('data-history-pill')->toContain('data-current-conversation-divider');
});

it('keeps the pills for when the beginning of the conversation is loaded', function () {
    previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();
    Message::factory()->for($current)->count(ConversationThread::MESSAGES_PER_PAGE + 1)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->assertDontSeeHtml('data-history-pill')
        ->assertSeeHtml('data-history-toggle');
});

it('has no history button nor pills without previous conversations', function () {
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->assertDontSeeHtml('data-history-toggle')
        ->assertDontSeeHtml('data-history-pill');
});
