<?php

use App\Filament\Pages\Atendimento;
use App\Filament\Resources\Conversations\Pages\ListConversations;
use App\Livewire\Chat\ConversationList;
use App\Livewire\Chat\ConversationThread;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Support\AiClosureCounter;
use App\Support\PendingCounter;
use Livewire\Livewire;

it('hides legacy conversations from every default query', function () {
    $legacy = Conversation::factory()->legacy()->create();

    expect(Conversation::query()->whereKey($legacy->id)->exists())->toBeFalse()
        ->and(Conversation::query()->closed()->count())->toBe(0)
        ->and(Conversation::withLegacy()->whereKey($legacy->id)->exists())->toBeTrue()
        ->and(Conversation::legacyOnly()->count())->toBe(1);
});

it('lists only legacy conversations in legacyOnly', function () {
    Conversation::factory()->closed()->create();
    $legacy = Conversation::factory()->legacy()->create();

    expect(Conversation::legacyOnly()->pluck('id')->all())->toBe([$legacy->id])
        ->and(Conversation::withLegacy()->count())->toBe(2);
});

it('keeps simulations hidden when legacy is asked for', function () {
    Conversation::factory()->simulation()->for(Contact::factory()->simulation())->create();

    expect(Conversation::withLegacy()->count())->toBe(0);
});

it('stores the jetsales fields of a legacy conversation', function () {
    $legacy = Conversation::factory()->legacy()->create([
        'jetsales_ticket_id' => 990001,
        'jetsales_status' => 'open',
        'jetsales_data' => ['id' => '990001', 'queueId' => '230'],
    ]);

    $fresh = Conversation::legacyOnly()->findOrFail($legacy->id);

    expect($fresh->is_legacy)->toBeTrue()
        ->and($fresh->jetsales_ticket_id)->toBe(990001)
        ->and($fresh->jetsales_status)->toBe('open')
        ->and($fresh->jetsales_data)->toBe(['id' => '990001', 'queueId' => '230'])
        ->and($fresh->isOpen())->toBeFalse()
        ->and(Conversation::factory()->create()->fresh()->is_legacy)->toBeFalse();
});

it('resolves the legacy conversation of a message and keeps its jetsales id', function () {
    $legacy = Conversation::factory()->legacy()->create();
    $message = Message::factory()->for($legacy)->create(['jetsales_id' => '0a0a0a0a-1111-4222-8333-444444444444']);

    $fresh = Message::query()->findOrFail($message->id);

    expect($fresh->conversation->id)->toBe($legacy->id)
        ->and($fresh->jetsales_id)->toBe('0a0a0a0a-1111-4222-8333-444444444444');
});

it('does not show legacy conversations on the board', function () {
    loginAsAttendant();
    $stage = Stage::factory()->create(['name' => 'ATENDIMENTO']);
    Conversation::factory()->for($stage)->for(Contact::factory()->state(['name' => 'Rafaela Ferreira']))->create();
    Conversation::factory()->legacy()->for($stage)->for(Contact::factory()->state(['name' => 'Cliente Antigo']))->create();

    Livewire::test(Atendimento::class)
        ->assertSee('Rafaela Ferreira')
        ->assertDontSee('Cliente Antigo');
});

it('does not list legacy conversations in the Chat tabs', function () {
    loginAsAttendant();
    Conversation::factory()->closed()->for(Contact::factory()->state(['name' => 'Fechada Normal']))->create();
    Conversation::factory()->legacy()->for(Contact::factory()->state(['name' => 'Cliente Antigo']))->create();

    Livewire::test(ConversationList::class)
        ->call('setTab', 'todas')
        ->assertDontSee('Cliente Antigo')
        ->call('setTab', 'fechados')
        ->assertSee('Fechada Normal')
        ->assertDontSee('Cliente Antigo');
});

it('does not count legacy conversations as pending or as closed by the ai', function () {
    Conversation::factory()->legacy()->create(['closed_by_ai' => true, 'ai_closure_reviewed_at' => null, 'unread_count' => 3]);

    expect(PendingCounter::count(User::factory()->create()))->toBe(0)
        ->and(AiClosureCounter::count())->toBe(0);
});

it('does not list legacy conversations in the Conversas resource', function () {
    loginAsAdministrator();
    $real = Conversation::factory()->closed()->create();
    $legacy = Conversation::factory()->legacy()->create();

    Livewire::test(ListConversations::class)
        ->assertCanSeeTableRecords([$real])
        ->assertCanNotSeeTableRecords([$legacy]);
});

it('leaves legacy conversations alone when closing silent ai conversations', function () {
    ClosingReason::factory()->create(['name' => 'Sem resposta']);
    $stage = Stage::factory()->handledByAi()->create();
    $legacy = Conversation::factory()->legacy()->for($stage)->create(['last_message_at' => now()->subHours(25)]);
    Message::factory()->for($legacy)->ai()->create(['created_at' => now()->subHours(25)]);
    $closedAt = Conversation::legacyOnly()->findOrFail($legacy->id)->closed_at;

    $this->artisan('bela:close-silent')->expectsOutput('Fechadas: 0')->assertSuccessful();

    expect(Conversation::legacyOnly()->findOrFail($legacy->id)->closed_at->equalTo($closedAt))->toBeTrue();
});

it('never opens a legacy conversation in the Chat thread', function () {
    loginAsAttendant();
    $legacy = Conversation::factory()->legacy()->create();

    $component = Livewire::test(ConversationThread::class, ['conversationId' => $legacy->id]);

    expect($component->instance()->conversation)->toBeNull();

    $component->set('body', 'Olá, tudo bem?')->call('send');

    expect(Message::query()->where('conversation_id', $legacy->id)->count())->toBe(0);
});

it('lists every legacy conversation of the contact as previous, even a newer one', function () {
    $contact = Contact::factory()->create();
    $current = Conversation::factory()->for($contact)->create(['opened_at' => now()->subDays(2)]);
    $older = Conversation::factory()->legacy()->for($contact)->create(['opened_at' => now()->subYear()]);
    $newer = Conversation::factory()->legacy()->for($contact)->create(['opened_at' => now()->subDay()]);
    Conversation::factory()->legacy()->create();

    expect(Conversation::previousOf($current)->pluck('id')->all())->toBe([$newer->id, $older->id])
        ->and(Conversation::previousOf($current)->count())->toBe(2);

    $listed = Conversation::query()->withCount('contactConversations')->findOrFail($current->id);

    expect($listed->isReturning())->toBeTrue()
        ->and($listed->previousConversationsCount())->toBe(2);
});

it('orders legacy and regular previous conversations together by opening date', function () {
    $contact = Contact::factory()->create();
    $legacyOld = Conversation::factory()->legacy()->for($contact)->create(['opened_at' => now()->subDays(30)]);
    $closed = Conversation::factory()->closed()->for($contact)->create(['opened_at' => now()->subDays(20)]);
    $legacyRecent = Conversation::factory()->legacy()->for($contact)->create(['opened_at' => now()->subDays(10)]);
    $current = Conversation::factory()->for($contact)->create(['opened_at' => now()->subDay()]);
    $after = Conversation::factory()->for($contact)->closed()->create(['opened_at' => now()->addDay()]);

    expect(Conversation::previousOf($current)->pluck('id')->all())->toBe([$legacyRecent->id, $closed->id, $legacyOld->id])
        ->and(Conversation::previousOf($current)->pluck('id'))->not->toContain($after->id);
});
