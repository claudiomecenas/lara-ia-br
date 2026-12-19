<?php

use App\Actions\Atendimento\AcceptConversation;
use App\Actions\Atendimento\CloseConversation;
use App\Actions\Atendimento\HandOffFromAi;
use App\Actions\Atendimento\RecordInboundMessage;
use App\Actions\Atendimento\SendAgentMessage;
use App\Actions\Atendimento\TransferConversation;
use App\Events\ConversationChanged;
use App\Events\ConversationHandedOff;
use App\Events\MessageReceived;
use App\Filament\Resources\Conversations\Pages\EditConversation;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function () {
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->contact = Contact::factory()->create(['name' => 'Marina Duarte']);
});

it('alerts the team when a lead writes to a human conversation', function () {
    $user = User::factory()->create();
    $conversation = Conversation::factory()->for($this->atendimento)->for($this->contact)->assignedTo($user)->create();
    Event::fake([MessageReceived::class, ConversationChanged::class]);

    app(RecordInboundMessage::class)->handle($conversation, str_repeat('Quero fechar o transfer. ', 10));

    Event::assertDispatched(MessageReceived::class, function (MessageReceived $event) use ($conversation, $user): bool {
        return $event->conversationId === $conversation->id
            && $event->assignedUserId === $user->id
            && $event->pending === false
            && $event->contactName === 'Marina Duarte'
            && mb_strlen($event->preview) === 120
            && $event->broadcastAs() === 'message.received';
    });
});

it('marks a lead message on a conversation without attendant as pending', function () {
    $conversation = Conversation::factory()->for($this->atendimento)->for($this->contact)->create();
    Event::fake([MessageReceived::class]);

    app(RecordInboundMessage::class)->handle($conversation, 'oi');

    Event::assertDispatched(MessageReceived::class, fn (MessageReceived $event): bool => $event->pending && $event->assignedUserId === null);
});

it('does not alert the team while the ai handles the conversation', function () {
    $conversation = Conversation::factory()->for($this->sdr)->for($this->contact)->create();
    Event::fake([MessageReceived::class, ConversationChanged::class]);

    app(RecordInboundMessage::class)->handle($conversation, 'oi, Bela');

    Event::assertNotDispatched(MessageReceived::class);
    Event::assertDispatched(ConversationChanged::class);
});

it('marks the hand-off, clears the ai unread count and alerts the team', function () {
    $conversation = Conversation::factory()->for($this->sdr)->for($this->contact)->create(['unread_count' => 3]);
    Event::fake([ConversationHandedOff::class]);

    app(HandOffFromAi::class)->handle($conversation, 'Resumo', 'Bela');

    expect($conversation->handed_off_at)->not->toBeNull()
        ->and($conversation->unread_count)->toBe(0)
        ->and($conversation->wasHandedOff())->toBeTrue();
    Event::assertDispatched(ConversationHandedOff::class, function (ConversationHandedOff $event) use ($conversation): bool {
        return $event->conversationId === $conversation->id
            && $event->contactName === 'Marina Duarte'
            && $event->stageName === 'ATENDIMENTO'
            && $event->aiName === 'Bela'
            && $event->broadcastAs() === 'conversation.handed-off';
    });
});

it('clears the hand-off mark once someone takes the conversation', function (string $how) {
    $conversation = Conversation::factory()->for($this->sdr)->for($this->contact)->create();
    app(HandOffFromAi::class)->handle($conversation, 'Resumo', 'Bela');
    expect($conversation->refresh()->handed_off_at)->not->toBeNull();
    $user = User::factory()->create();

    match ($how) {
        'accept' => app(AcceptConversation::class)->handle($conversation, $user),
        'transfer' => app(TransferConversation::class)->handle($conversation, $user, $user),
        'reply' => app(SendAgentMessage::class)->handle($conversation, $user, 'Olá!'),
        'close' => app(CloseConversation::class)->handle($conversation, $user, ClosingReason::factory()->create(), 'Resumo final'),
        'resource form' => (function () use ($conversation, $user): void {
            loginAsAdministrator();
            Livewire::test(EditConversation::class, ['record' => $conversation->id])
                ->fillForm(['assigned_user_id' => $user->id])
                ->call('save')
                ->assertHasNoFormErrors();
        })(),
    };

    expect($conversation->refresh()->handed_off_at)->toBeNull();
})->with(['accept', 'transfer', 'reply', 'close', 'resource form']);

it('knows which conversations need the team attention', function () {
    $unread = Conversation::factory()->for($this->atendimento)->create(['unread_count' => 2]);
    $aiUnread = Conversation::factory()->for($this->sdr)->create(['unread_count' => 2]);
    $handedOff = Conversation::factory()->for($this->atendimento)->create(['handed_off_at' => now()]);
    $closed = Conversation::factory()->for($this->atendimento)->closed()->create(['unread_count' => 2]);
    $read = Conversation::factory()->for($this->atendimento)->create();

    $loaded = Conversation::query()->with('stage')->get()->keyBy('id');

    expect($loaded[$unread->id]->needsAttention())->toBeTrue()
        ->and($loaded[$aiUnread->id]->needsAttention())->toBeFalse()
        ->and($loaded[$handedOff->id]->needsAttention())->toBeTrue()
        ->and($loaded[$closed->id]->needsAttention())->toBeFalse()
        ->and($loaded[$read->id]->needsAttention())->toBeFalse();
});

it('tells the alerts which stage the message belongs to and whether it has people', function () {
    $conversation = Conversation::factory()->for($this->atendimento)->for($this->contact)->create();

    $without = MessageReceived::for($conversation, 'oi');
    $this->atendimento->users()->attach(User::factory()->create());
    $with = MessageReceived::for($conversation->fresh(), 'oi');

    expect($without->stageId)->toBe($this->atendimento->id)
        ->and($without->stageHasPeople)->toBeFalse()
        ->and($without->broadcastWith())->toMatchArray(['stage_id' => $this->atendimento->id, 'stage_has_people' => false])
        ->and($with->stageHasPeople)->toBeTrue()
        ->and($with->broadcastWith()['stage_has_people'])->toBeTrue();
});

it('sends the destination stage of the hand-off with its people flag', function (bool $linked) {
    $conversation = Conversation::factory()->for($this->sdr)->for($this->contact)->create();
    if ($linked) {
        $this->atendimento->users()->attach(User::factory()->create());
    }
    Event::fake([ConversationHandedOff::class]);

    app(HandOffFromAi::class)->handle($conversation, 'Resumo', 'Bela');

    Event::assertDispatched(ConversationHandedOff::class, fn (ConversationHandedOff $event): bool => $event->stageId === $this->atendimento->id
        && $event->stageHasPeople === $linked
        && $event->broadcastWith()['stage_id'] === $this->atendimento->id
        && $event->broadcastWith()['stage_has_people'] === $linked);
})->with([true, false]);
