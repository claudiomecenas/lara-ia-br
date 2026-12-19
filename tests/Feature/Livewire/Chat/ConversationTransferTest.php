<?php

use App\Enums\MessageType;
use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
});

function transferThread(Conversation $conversation): Testable
{
    return Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id]);
}

it('shows the transfer action on a pending conversation', function () {
    transferThread(Conversation::factory()->create())->assertActionVisible('transfer');
    transferThread(Conversation::factory()->assignedTo($this->me)->create())->assertActionVisible('transfer');
});

it('hides the transfer action with the AI and on a closed conversation', function () {
    transferThread(Conversation::factory()->for(Stage::factory()->handledByAi())->create())->assertActionHidden('transfer');
    transferThread(Conversation::factory()->closed()->create())->assertActionHidden('transfer');
});

it('lists active human stages except the current one in the stage field', function () {
    $current = Stage::factory()->create(['name' => 'ATUAL', 'position' => 0]);
    Stage::factory()->create(['name' => 'SEGUNDA', 'position' => 1]);
    Stage::factory()->handledByAi()->create(['name' => 'ETAPA DA IA', 'position' => 2]);
    Stage::factory()->inactive()->create(['name' => 'ARQUIVO', 'position' => 3]);
    $conversation = Conversation::factory()->for($current)->create();

    expect(array_values(transferThread($conversation)->instance()->transferStageOptions()))->toBe(['SEGUNDA']);
});

it('offers every user but the current assignee when no stage is chosen', function () {
    $other = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    expect(transferThread($conversation)->instance()->transferUserOptions(null))
        ->toHaveKey($other->id)
        ->not->toHaveKey($this->me->id);
});

it('offers only the people linked to the chosen stage, the current assignee included', function () {
    $linked = User::factory()->create();
    $outsider = User::factory()->create();
    $stage = Stage::factory()->create();
    $stage->users()->attach([$linked->id, $this->me->id]);
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    expect(transferThread($conversation)->instance()->transferUserOptions($stage->id))
        ->toHaveKeys([$linked->id, $this->me->id])
        ->not->toHaveKey($outsider->id);
});

it('offers every user for a stage with nobody linked', function () {
    $other = User::factory()->create();
    $stage = Stage::factory()->create();
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    expect(transferThread($conversation)->instance()->transferUserOptions($stage->id))
        ->toHaveKeys([$other->id, $this->me->id]);
});

it('hands the conversation over with stage, attendant and note', function () {
    $target = User::factory()->create();
    $stage = Stage::factory()->create(['position' => 1]);
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    transferThread($conversation)
        ->callAction('transfer', data: ['stage_id' => $stage->id, 'user_id' => $target->id, 'note' => 'Cliente quer cotação'])
        ->assertHasNoActionErrors();

    expect($conversation->refresh())->stage_id->toBe($stage->id)->assigned_user_id->toBe($target->id);

    $note = $conversation->messages()->where('type', MessageType::Note)->sole();
    expect($note->body)->toBe('Cliente quer cotação')->and($note->meta['note'])->toBe(Message::NOTE_TRANSFER);
});

it('hands the conversation over with only a stage', function () {
    $stage = Stage::factory()->create(['position' => 1]);
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    transferThread($conversation)->callAction('transfer', data: ['stage_id' => $stage->id]);

    expect($conversation->refresh())->stage_id->toBe($stage->id);
});

it('hands the conversation over with only an attendant', function () {
    $target = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    transferThread($conversation)->callAction('transfer', data: ['user_id' => $target->id]);

    expect($conversation->refresh()->assigned_user_id)->toBe($target->id);
});

it('refuses a submit with nothing chosen', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    $stageId = $conversation->stage_id;

    transferThread($conversation)
        ->callAction('transfer', data: [])
        ->assertNotified('Escolha a etapa, o atendente ou os dois');

    expect($conversation->refresh())->stage_id->toBe($stageId)->assigned_user_id->toBe($this->me->id);
});

it('tells in the attendant field what happens when it stays empty', function () {
    $stage = Stage::factory()->create(['position' => 1]);
    $thread = transferThread(Conversation::factory()->assignedTo($this->me)->create())->instance();

    expect($thread->transferUserPlaceholder(null))->toBe('Manter o atendente')
        ->and($thread->transferUserPlaceholder($stage->id))->toBe('Sem responsável (vai para Pendentes)');
});

it('clears the chosen attendant when the stage changes', function () {
    $target = User::factory()->create();
    $stage = Stage::factory()->create(['position' => 1]);

    transferThread(Conversation::factory()->assignedTo($this->me)->create())
        ->mountAction('transfer')
        ->fillForm(['user_id' => $target->id])
        ->assertActionDataSet(['user_id' => $target->id])
        ->fillForm(['stage_id' => $stage->id])
        ->assertActionDataSet(['stage_id' => $stage->id, 'user_id' => null]);
});
