<?php

use App\Actions\Atendimento\RecordInboundMessage;
use App\Enums\MessageType;
use App\Livewire\Chat\ConversationThread;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Support\AiClosureCounter;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
});

function thread(?Conversation $conversation): Testable
{
    return Livewire::test(ConversationThread::class, ['conversationId' => $conversation?->id]);
}

it('asks to select a conversation when none is open', function () {
    thread(null)->assertSee('Selecione uma conversa na lista');
});

it('shows the notice for an unknown conversation id', function () {
    Livewire::test(ConversationThread::class, ['conversationId' => 999999])
        ->assertSee('Selecione uma conversa na lista');
});

it('shows the notice when the open conversation is deleted while polling', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    $component = thread($conversation);

    $conversation->delete();

    $component->call('refreshThread')->assertSee('Selecione uma conversa na lista');
});

it('marks the conversation as read when opened', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create(['unread_count' => 5]);

    thread($conversation);

    expect($conversation->refresh()->unread_count)->toBe(0);
});

it('shows the header with contact, stage and attendant', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    thread($conversation)
        ->assertSee($conversation->contact->name)
        ->assertSee($conversation->contact->phone)
        ->assertSee($conversation->stage->name)
        ->assertSee($this->me->name);
});

it('shows the 50 most recent messages and loads older ones on demand', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    foreach (range(1, 60) as $number) {
        Message::factory()->for($conversation)->create(['body' => sprintf('Mensagem número %02d', $number)]);
    }

    thread($conversation)
        ->assertSee('Mensagem número 60')
        ->assertSee('Mensagem número 11')
        ->assertDontSee('Mensagem número 10')
        ->assertSee('Carregar mensagens anteriores')
        ->call('loadOlderMessages')
        ->assertSee('Mensagem número 01')
        ->assertDontSee('Carregar mensagens anteriores');
});

it('hides the load older button when everything fits', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    Message::factory()->count(3)->for($conversation)->create();

    thread($conversation)->assertDontSee('Carregar mensagens anteriores');
});

it('escapes html in message bodies and keeps line breaks', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    Message::factory()->for($conversation)->create(['body' => "<script>alert('x')</script>\nSegunda linha"]);

    thread($conversation)
        ->assertDontSeeHtml("<script>alert('x')</script>")
        ->assertSee("<script>alert('x')</script>")
        ->assertSeeHtml('whitespace-pre-line');
});

it('sends a message and clears the field', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    thread($conversation)
        ->set('body', 'Olá, tudo bem?')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('body', '')
        ->assertSee('Olá, tudo bem?')
        ->assertDispatched('conversation-updated');

    expect($conversation->messages()->where('type', MessageType::Outbound)->value('body'))->toBe('Olá, tudo bem?');
});

it('validates the message body', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    thread($conversation)->set('body', '   ')->call('send')->assertHasErrors(['body' => 'required']);
    thread($conversation)->set('body', str_repeat('a', 4001))->call('send')->assertHasErrors(['body' => 'max']);
});

it('notifies instead of sending when someone closed the conversation meanwhile', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    $component = thread($conversation);

    $conversation->forceFill(['closed_at' => now()])->save();

    $component->set('body', 'Ainda está aí?')
        ->call('send')
        ->assertNotified('Esta conversa não aceita mensagens');

    expect($conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
});

it('hides the composer for closed conversations and for the ai stage', function () {
    thread(Conversation::factory()->closed()->create())
        ->assertSee('Conversa fechada')
        ->assertDontSeeHtml('wire:submit="send"');

    thread(Conversation::factory()->for(Stage::factory()->handledByAi())->create())
        ->assertSee('Com a '.config('services.n8n.ai_name'))
        ->assertDontSeeHtml('wire:submit="send"');
});

it('shows each header action only in the right state', function () {
    $ai = Conversation::factory()->for(Stage::factory()->handledByAi())->create();
    thread($ai)->assertActionVisible('takeOver')
        ->assertActionHidden('accept')->assertActionHidden('close')->assertActionHidden('reopen');

    $pending = Conversation::factory()->create();
    thread($pending)->assertActionVisible('accept')
        ->assertActionHidden('takeOver')->assertActionHidden('close')->assertActionVisible('transfer');

    $active = Conversation::factory()->assignedTo($this->me)->create();
    thread($active)->assertActionVisible('close')->assertActionVisible('returnToPending')->assertActionVisible('transfer')
        ->assertActionHidden('accept')->assertActionHidden('reopen');

    $closed = Conversation::factory()->closed()->create();
    thread($closed)->assertActionVisible('reopen')
        ->assertActionHidden('close')->assertActionHidden('accept');
});

it('does not render the hidden header actions at all', function () {
    $active = Conversation::factory()->assignedTo($this->me)->create();
    thread($active)
        ->assertSee('Fechar')->assertSee('Transferir')->assertSee('Retornar')
        ->assertDontSee('Reabrir')->assertDontSee('Iniciar atendimento')->assertDontSee('Aceitar');

    $closed = Conversation::factory()->closed()->create();
    thread($closed)
        ->assertSee('Reabrir')
        ->assertDontSee('Fechar')->assertDontSee('Transferir')->assertDontSee('Aceitar')->assertDontSee('Iniciar atendimento');

    $ai = Conversation::factory()->for(Stage::factory()->handledByAi())->create();
    thread($ai)
        ->assertSee('Iniciar atendimento')
        ->assertDontSee('Aceitar')->assertDontSee('Reabrir')->assertDontSee('Fechar');
});

it('runs the header actions', function () {
    $target = User::factory()->create();

    $pending = Conversation::factory()->create();
    thread($pending)->callAction('accept')->assertDispatched('conversation-updated');
    expect($pending->refresh()->assigned_user_id)->toBe($this->me->id);

    thread($pending)->callAction('transfer', data: ['user_id' => $target->id]);
    expect($pending->refresh()->assigned_user_id)->toBe($target->id);

    thread($pending)->callAction('returnToPending');
    expect($pending->refresh()->assigned_user_id)->toBeNull();

    thread($pending)->callAction('accept');
    $reason = ClosingReason::factory()->create();
    thread($pending)->callAction('close', data: ['closing_reason_id' => $reason->id, 'summary' => 'Encerrado.']);
    expect($pending->refresh()->isOpen())->toBeFalse()
        ->and($pending->closing_reason_id)->toBe($reason->id);

    $withAi = Conversation::factory()->for(Stage::factory()->handledByAi()->state(['position' => 0]))->create();
    thread($withAi)->callAction('takeOver');
    expect($withAi->refresh()->assigned_user_id)->toBe($this->me->id)
        ->and($withAi->isHandledByAi())->toBeFalse();
});

it('disables browser scroll anchoring so loading older messages keeps the position', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    thread($conversation)->assertSeeHtml('[overflow-anchor:none]');
});

it('reopening opens a new conversation and selects it', function () {
    Stage::factory()->create(['position' => 0]);
    $closed = Conversation::factory()->closed()->create();

    thread($closed)
        ->callAction('reopen')
        ->assertDispatched('conversation-updated')
        ->assertDispatched('conversation-selected');

    $new = Conversation::query()->open()->where('contact_id', $closed->contact_id)->firstOrFail();
    expect($new->id)->not->toBe($closed->id)
        ->and($closed->refresh()->isOpen())->toBeFalse();
});

it('reopening a contact with an open conversation notifies and selects the open one', function () {
    Stage::factory()->create(['position' => 0]);
    $closed = Conversation::factory()->closed()->create();
    $open = Conversation::factory()->for($closed->contact)->create();

    thread($closed)
        ->callAction('reopen')
        ->assertNotified('O contato já tem uma conversa aberta')
        ->assertDispatched('conversation-selected', conversationId: $open->id);

    expect(Conversation::query()->where('contact_id', $closed->contact_id)->count())->toBe(2);
});

it('shows a new lead message as soon as its conversation changes', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    $component = thread($conversation)->assertDontSee('Fechado, pode reservar');
    app(RecordInboundMessage::class)->handle($conversation, 'Fechado, pode reservar');

    $component->dispatch('echo-private:atendimento,.conversation.changed', ['conversation_id' => $conversation->id])
        ->assertSee('Fechado, pode reservar');
    expect($conversation->refresh()->unread_count)->toBe(0);
});

it('ignores changes of other conversations', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    $other = Conversation::factory()->create();
    $component = thread($conversation);
    app(RecordInboundMessage::class)->handle($conversation, 'Mensagem ainda não vista');

    $component->dispatch('echo-private:atendimento,.conversation.changed', ['conversation_id' => $other->id])
        ->assertDontSee('Mensagem ainda não vista');
});

it('refreshes after the real-time connection comes back', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    $component = thread($conversation);
    app(RecordInboundMessage::class)->handle($conversation, 'Chegou durante a queda');

    $component->dispatch('lara-realtime-reconnected')->assertSee('Chegou durante a queda');
});

it("warns before replying to a colleague's conversation", function () {
    $colleague = User::factory()->create(['name' => 'Aliah']);

    thread(Conversation::factory()->assignedTo($colleague)->create())
        ->assertSee('Conversa de Aliah · ao responder, passa para você');
    thread(Conversation::factory()->assignedTo($this->me)->create())
        ->assertDontSee('ao responder, passa para você');
    thread(Conversation::factory()->create())
        ->assertDontSee('Ao responder, ela passa para você.');
});

it('polls the open conversation only while disconnected from real time', function () {
    thread(Conversation::factory()->assignedTo($this->me)->create())
        ->assertDontSeeHtml('wire:poll')
        ->assertSeeHtml('window.laraRealtime?.connected');
});

it('marks an ai closure as reviewed when opened, clearing the counter for everyone', function () {
    $conversation = Conversation::factory()->closed()->create([
        'closed_by_ai' => true,
        'ai_closure_reviewed_at' => null,
        'closed_by_user_id' => null,
    ]);

    expect(AiClosureCounter::count())->toBe(1);

    thread($conversation);

    expect($conversation->fresh()->ai_closure_reviewed_at)->not->toBeNull()
        ->and(AiClosureCounter::count())->toBe(0);
});

it('shows who closed the conversation, the reason and when', function () {
    $closedAt = CarbonImmutable::parse('2026-10-19 14:32');
    $byAi = Conversation::factory()->closed()->create([
        'closed_by_ai' => true,
        'closed_by_user_id' => null,
        'closed_at' => $closedAt,
        'closing_reason_id' => ClosingReason::factory()->create(['name' => 'Preço'])->id,
    ]);
    $byPerson = Conversation::factory()->closed()->create([
        'closed_at' => $closedAt,
        'closed_by_user_id' => User::factory()->create(['name' => 'Aliah Fictícia'])->id,
        'closing_reason_id' => ClosingReason::factory()->create(['name' => 'Contratou'])->id,
    ]);

    // Closed at 14:32 UTC, shown in São Paulo time.
    thread($byAi)->assertSee('Fechada pela Bela · Preço · 19/10 11:32');
    thread($byPerson)->assertSee('Fechada por Aliah Fictícia · Contratou · 19/10 11:32');
});

it('describes the contact context the ai received', function (?array $context, ?string $line) {
    $conversation = Conversation::factory()->assignedTo($this->me)->create(['contact_context' => $context]);

    $component = thread($conversation);

    expect($component->instance()->contactContextLine())->toBe($line);

    if ($line !== null) {
        $component->assertSee($line);
    }
})->with([
    'no snapshot' => [null, null],
    'unconfigured' => [['kind' => 'new', 'lookup' => 'unconfigured', 'previous_conversations' => 0, 'client' => null], null],
    'unavailable' => [['kind' => 'new', 'lookup' => 'unavailable', 'previous_conversations' => 0, 'client' => null], 'LaraTransfer indisponível'],
    'new lead' => [['kind' => 'new', 'lookup' => 'ok', 'previous_conversations' => 0, 'client' => null], 'Lead novo'],
    'returning once' => [['kind' => 'returning', 'lookup' => 'ok', 'previous_conversations' => 1, 'client' => null], 'Já conversou 1 vez'],
    'returning twice' => [['kind' => 'returning', 'lookup' => 'ok', 'previous_conversations' => 2, 'client' => null], 'Já conversou 2 vezes'],
    'client' => [[
        'kind' => 'client',
        'lookup' => 'ok',
        'previous_conversations' => 3,
        'client' => [
            'name' => 'Cliente Fictício',
            'since' => '2024-01-10',
            'transfers_count' => 4,
            'transfers' => [
                ['date' => '2026-09-12', 'time' => '08:00', 'origin' => 'Hotel Fictício', 'destination' => 'Aeroporto de Guarulhos', 'pax' => 2, 'bags' => 2, 'stops' => 0, 'round_trip' => false, 'origin_back' => null, 'destination_back' => null, 'car_type' => 'Sedan', 'transfer_type' => 'Privativo', 'situation' => 'Concluído'],
                ['date' => '2026-08-01', 'time' => '10:00', 'origin' => 'Aeroporto de Guarulhos', 'destination' => 'Hotel Fictício', 'pax' => 2, 'bags' => 2, 'stops' => 0, 'round_trip' => false, 'origin_back' => null, 'destination_back' => null, 'car_type' => 'Sedan', 'transfer_type' => 'Privativo', 'situation' => 'Concluído'],
            ],
        ],
        'fetched_at' => '2026-10-19T10:00:00-03:00',
    ], 'Cliente do LaraTransfer · 4 transfers · último em 12/09: Hotel Fictício → Aeroporto de Guarulhos'],
]);

it('shows the validation error under the message field', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    $component = thread($conversation)->set('body', '   ')->call('send')->assertHasErrors(['body' => 'required']);

    expect($component->html())->toContain($component->errors()->first('body'));
});

it('shows the three looks of an internal note', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    Message::factory()->for($conversation)->note()->create(['body' => 'nota da equipe', 'sender_name' => 'Aliah', 'meta' => ['note' => Message::NOTE_TEAM]]);
    Message::factory()->for($conversation)->note()->create(['body' => 'nota da transferencia', 'sender_name' => 'Aliah', 'meta' => ['note' => Message::NOTE_TRANSFER]]);
    Message::factory()->for($conversation)->note()->create(['body' => 'nota da ia', 'sender_name' => 'Bela', 'meta' => null]);

    thread($conversation)
        ->assertSeeHtml('data-note="team"')
        ->assertSeeHtml('data-note="transfer"')
        ->assertSeeHtml('data-note="ai"')
        ->assertSee('Nota interna · Aliah')
        ->assertSee('Nota da transferência · Aliah')
        ->assertSee('Nota interna · Bela');
});

it('a note with markup shows as text', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    Message::factory()->for($conversation)->note()->create(['body' => '<b>oi</b>', 'sender_name' => 'Aliah', 'meta' => ['note' => Message::NOTE_TEAM]]);

    thread($conversation)->assertDontSeeHtml('<b>oi</b>')->assertSee('<b>oi</b>');
});
