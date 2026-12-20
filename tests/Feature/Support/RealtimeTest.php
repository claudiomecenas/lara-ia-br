<?php

use App\Actions\Atendimento\RecordInboundMessage;
use App\Actions\Atendimento\ReorderStages;
use App\Events\ConversationChanged;
use App\Events\StagesChanged;
use App\Filament\Resources\Conversations\Pages\EditConversation;
use App\Models\Conversation;
use App\Models\Stage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

it('sends one conversation change per conversation per transaction', function () {
    $first = Conversation::factory()->create();
    $second = Conversation::factory()->create();
    Event::fake([ConversationChanged::class]);

    DB::transaction(function () use ($first, $second): void {
        $first->forceFill(['unread_count' => 1])->save();
        $first->forceFill(['unread_count' => 2])->save();
        $first->forceFill(['unread_count' => 3])->save();
        $second->forceFill(['unread_count' => 1])->save();
    });

    Event::assertDispatchedTimes(ConversationChanged::class, 2);
});

it('sends nothing when the transaction rolls back', function () {
    $conversation = Conversation::factory()->create();
    Event::fake([ConversationChanged::class]);

    try {
        DB::transaction(function () use ($conversation): void {
            $conversation->forceFill(['unread_count' => 5])->save();

            throw new RuntimeException('falhou');
        });
    } catch (RuntimeException) {
    }

    Event::assertNotDispatched(ConversationChanged::class);
});

it('never lets a broadcast failure escape', function () {
    $conversation = Conversation::factory()->create();
    Event::listen(ConversationChanged::class, fn () => throw new RuntimeException('reverb fora do ar'));

    $message = app(RecordInboundMessage::class)->handle($conversation, 'oi');

    expect($message->exists)->toBeTrue()
        ->and($conversation->messages()->whereKey($message->id)->exists())->toBeTrue();
});

it('reports conversation changes made by Filament forms', function () {
    loginAsAdministrator();
    $conversation = Conversation::factory()->create(['unread_count' => 3]);
    Event::fake([ConversationChanged::class]);

    Livewire::test(EditConversation::class, ['record' => $conversation->id])
        ->fillForm(['unread_count' => 0])
        ->call('save')
        ->assertHasNoFormErrors();

    Event::assertDispatched(ConversationChanged::class, fn (ConversationChanged $event) => $event->conversationId === $conversation->id);
});

it('reports stage reordering and stage creation', function () {
    $stage = Stage::factory()->create();
    Stage::factory()->create();
    Event::fake([StagesChanged::class]);

    app(ReorderStages::class)->handle($stage, 1);
    Stage::factory()->create();

    Event::assertDispatchedTimes(StagesChanged::class, 2);
});

it('broadcasts a small conversation payload on the atendimento channel of the company', function () {
    $conversation = Conversation::factory()->create();

    $event = ConversationChanged::for($conversation);

    expect($event->broadcastWith())->toBe([
        'conversation_id' => $conversation->id,
        'stage_id' => $conversation->stage_id,
        'assigned_user_id' => $conversation->assigned_user_id,
        'closed' => false,
    ])
        ->and($event->broadcastAs())->toBe('conversation.changed')
        ->and($event->broadcastOn()[0]->name)->toBe('private-atendimento.principal');
});
