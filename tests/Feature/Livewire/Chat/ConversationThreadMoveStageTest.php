<?php

use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use App\Models\Stage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
});

function moveThread(Conversation $conversation): Testable
{
    return Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id]);
}

it('moves the open conversation to the top of the chosen stage', function () {
    $from = Stage::factory()->create(['position' => 0]);
    $to = Stage::factory()->create(['name' => 'Negociação', 'position' => 1]);
    $existing = Conversation::factory()->for($to)->create(['position' => 0]);
    $conversation = Conversation::factory()->for($from)->assignedTo($this->me)->create();

    moveThread($conversation)
        ->callAction('moveStage', data: ['stage_id' => $to->id])
        ->assertNotified('Conversa movida para Negociação')
        ->assertDispatched('conversation-updated');

    expect($conversation->refresh())->stage_id->toBe($to->id)->position->toBe(0)
        ->and($existing->refresh()->position)->toBe(1);
});

it('offers every active stage but the current one, in board order', function () {
    $current = Stage::factory()->create(['name' => 'ATUAL', 'position' => 0]);
    Stage::factory()->create(['name' => 'TERCEIRA', 'position' => 2]);
    Stage::factory()->create(['name' => 'SEGUNDA', 'position' => 1]);
    Stage::factory()->inactive()->create(['name' => 'ARQUIVO', 'position' => 3]);
    $conversation = Conversation::factory()->for($current)->create();

    moveThread($conversation)
        ->mountAction('moveStage')
        ->assertSeeInOrder(['SEGUNDA', 'TERCEIRA'])
        ->assertDontSee('ARQUIVO');

    expect(moveThread($conversation)->instance()->moveStageOptions())
        ->toBe(Stage::query()->active()->ordered()->whereKeyNot($current->id)->pluck('name', 'id')->all())
        ->not->toHaveKey($current->id);
});

it('hides the move action on a closed conversation', function () {
    moveThread(Conversation::factory()->closed()->create())->assertActionHidden('moveStage');
});

it('shows the move action while the conversation is with the AI and while pending', function () {
    $withAi = Conversation::factory()->for(Stage::factory()->handledByAi())->create();
    $pending = Conversation::factory()->create();

    moveThread($withAi)->assertActionVisible('moveStage');
    moveThread($pending)->assertActionVisible('moveStage');
});

it('does not announce a move when the conversation was closed meanwhile', function () {
    $to = Stage::factory()->create(['name' => 'Reserva']);
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    $original = $conversation->stage_id;
    $component = moveThread($conversation)->mountAction('moveStage');

    Conversation::query()->whereKey($conversation->id)->update(['closed_at' => now()]);

    $component->setActionData(['stage_id' => $to->id])->callMountedAction()
        ->assertNotNotified('Conversa movida para Reserva');

    expect($conversation->refresh()->stage_id)->toBe($original);
});

it('refuses a stage that is no longer active', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    $original = $conversation->stage_id;
    $inactive = Stage::factory()->inactive()->create();

    moveThread($conversation)
        ->callAction('moveStage', data: ['stage_id' => $inactive->id])
        ->assertHasFormErrors(['stage_id']);

    expect($conversation->refresh()->stage_id)->toBe($original);
});

it('requires a stage', function () {
    moveThread(Conversation::factory()->create())
        ->callAction('moveStage', data: ['stage_id' => null])
        ->assertHasFormErrors(['stage_id' => 'required']);
});
