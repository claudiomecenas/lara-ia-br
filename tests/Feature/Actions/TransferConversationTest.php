<?php

use App\Actions\Atendimento\TransferConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->logistica = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 2]);
    $this->aliah = User::factory()->create(['name' => 'Aliah']);
    $this->ingrid = User::factory()->create(['name' => 'Ingrid']);
    $this->conversation = Conversation::factory()->for($this->atendimento)->assignedTo($this->aliah)->create();
});

function transferEventBody(Conversation $conversation): ?string
{
    return $conversation->messages()->where('type', MessageType::Event)->latest('id')->value('body');
}

it('transfers only the stage', function () {
    Conversation::factory()->for($this->logistica)->create(['position' => 0]);

    app(TransferConversation::class)->handle($this->conversation, $this->aliah, stage: $this->logistica);

    expect($this->conversation->stage_id)->toBe($this->logistica->id)
        ->and($this->conversation->assigned_user_id)->toBeNull()
        ->and($this->conversation->position)->toBe(0)
        ->and(transferEventBody($this->conversation))->toBe('Aliah transferiu a conversa para LOGISTICA');
});

it('names the actor when only the stage changes, whoever the attendant was', function () {
    $felipe = User::factory()->create(['name' => 'Felipe']);

    app(TransferConversation::class)->handle($this->conversation, $felipe, stage: $this->logistica);

    expect(transferEventBody($this->conversation))->toBe('Felipe transferiu a conversa para LOGISTICA');
});

it('transfers only the attendant', function () {
    app(TransferConversation::class)->handle($this->conversation, $this->aliah, $this->ingrid);

    expect($this->conversation->stage_id)->toBe($this->atendimento->id)
        ->and($this->conversation->assigned_user_id)->toBe($this->ingrid->id)
        ->and(transferEventBody($this->conversation))->toBe('Atendimento transferido de Aliah para Ingrid');
});

it('assigns a pending conversation to an attendant', function () {
    $pending = Conversation::factory()->for($this->atendimento)->create();

    app(TransferConversation::class)->handle($pending, $this->aliah, $this->ingrid);

    expect($pending->assigned_user_id)->toBe($this->ingrid->id)
        ->and(transferEventBody($pending))->toBe('Atendimento atribuído a Ingrid');
});

it('transfers the stage and the attendant', function () {
    app(TransferConversation::class)->handle($this->conversation, $this->aliah, $this->ingrid, $this->logistica);

    expect($this->conversation->stage_id)->toBe($this->logistica->id)
        ->and($this->conversation->assigned_user_id)->toBe($this->ingrid->id)
        ->and($this->conversation->position)->toBe(0)
        ->and(transferEventBody($this->conversation))->toBe('Atendimento transferido de Aliah para Ingrid, em LOGISTICA');
});

it('assigns a pending conversation in another stage', function () {
    $pending = Conversation::factory()->for($this->atendimento)->create();

    app(TransferConversation::class)->handle($pending, $this->aliah, $this->ingrid, $this->logistica);

    expect($pending->stage_id)->toBe($this->logistica->id)
        ->and(transferEventBody($pending))->toBe('Atendimento atribuído a Ingrid, em LOGISTICA');
});

it('moving to another stage keeping the same attendant', function () {
    Conversation::factory()->for($this->logistica)->create(['position' => 0]);
    $felipe = User::factory()->create(['name' => 'Felipe']);

    app(TransferConversation::class)->handle($this->conversation, $felipe, $this->aliah, $this->logistica);

    expect($this->conversation->stage_id)->toBe($this->logistica->id)
        ->and($this->conversation->assigned_user_id)->toBe($this->aliah->id)
        ->and($this->conversation->position)->toBe(0)
        ->and(transferEventBody($this->conversation))->toBe('Felipe transferiu a conversa para LOGISTICA, com Aliah');
});

it('records the note right after the event', function () {
    app(TransferConversation::class)->handle($this->conversation, $this->aliah, $this->ingrid, note: '  Cliente quer van.  ');

    $event = $this->conversation->messages()->where('type', MessageType::Event)->latest('id')->firstOrFail();
    $note = $this->conversation->messages()->where('type', MessageType::Note)->sole();

    expect($note->id)->toBeGreaterThan($event->id)
        ->and($note->isTransferNote())->toBeTrue()
        ->and($note->meta)->toBe(['note' => Message::NOTE_TRANSFER])
        ->and($note->user_id)->toBe($this->aliah->id)
        ->and($note->sender_name)->toBe('Aliah')
        ->and($note->body)->toBe('Cliente quer van.');
});

it('records no note without one', function (?string $note) {
    app(TransferConversation::class)->handle($this->conversation, $this->aliah, $this->ingrid, note: $note);

    expect($this->conversation->messages()->where('type', MessageType::Note)->exists())->toBeFalse()
        ->and(transferEventBody($this->conversation))->toBe('Atendimento transferido de Aliah para Ingrid');
})->with(['null' => [null], 'empty' => [''], 'only spaces' => ["  \n "]]);

it('refuses a note that is too long and records nothing', function () {
    expect(fn () => app(TransferConversation::class)->handle($this->conversation, $this->aliah, $this->ingrid, $this->logistica, str_repeat('a', 2001)))
        ->toThrow(ConversationActionNotAllowed::class, 'A nota passa de 2.000 caracteres');

    $this->conversation->refresh();
    expect($this->conversation->assigned_user_id)->toBe($this->aliah->id)
        ->and($this->conversation->stage_id)->toBe($this->atendimento->id)
        ->and($this->conversation->messages()->count())->toBe(0);
});

it('makes the transferred conversation wait for a reply', function () {
    Carbon::setTestNow('2026-11-16 12:00:00');

    app(TransferConversation::class)->handle($this->conversation, $this->aliah, $this->ingrid);

    expect($this->conversation->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-16 12:00:00');
});

it('keeps the time the conversation was already waiting since', function () {
    $this->conversation->forceFill(['awaiting_reply_since' => '2026-11-16 09:00:00'])->save();

    app(TransferConversation::class)->handle($this->conversation, $this->aliah, $this->ingrid);

    expect($this->conversation->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-16 09:00:00');
});

it('does not mark the wait when asked not to', function () {
    app(TransferConversation::class)->handle($this->conversation, $this->aliah, $this->ingrid, markAwaiting: false);

    expect($this->conversation->awaiting_reply_since)->toBeNull();
});

it('treats the current stage as no stage', function () {
    app(TransferConversation::class)->handle($this->conversation, $this->aliah, $this->ingrid, $this->atendimento);

    expect($this->conversation->stage_id)->toBe($this->atendimento->id)
        ->and($this->conversation->assigned_user_id)->toBe($this->ingrid->id)
        ->and(transferEventBody($this->conversation))->toBe('Atendimento transferido de Aliah para Ingrid');
});

it('accepts a target outside the people of the stage', function () {
    $this->logistica->users()->attach(User::factory()->create());

    app(TransferConversation::class)->handle($this->conversation, $this->aliah, $this->ingrid, $this->logistica);

    expect($this->conversation->assigned_user_id)->toBe($this->ingrid->id)
        ->and($this->conversation->stage_id)->toBe($this->logistica->id);
});

it('refuses', function (Closure $setUp, string $message) {
    [$conversation, $target, $stage] = $setUp->call($this);
    $before = $conversation->refresh()->only(['stage_id', 'assigned_user_id', 'awaiting_reply_since']);

    expect(fn () => app(TransferConversation::class)->handle($conversation, $this->aliah, $target, $stage, 'Nota da transferência'))
        ->toThrow(ConversationActionNotAllowed::class, $message);

    expect($conversation->refresh()->only(['stage_id', 'assigned_user_id', 'awaiting_reply_since']))->toBe($before)
        ->and($conversation->messages()->whereIn('type', [MessageType::Event, MessageType::Note])->count())->toBe(0);
})->with([
    'nothing chosen' => [fn () => [$this->conversation, null, null], 'Escolha a etapa, o atendente ou os dois'],
    'only the current stage' => [fn () => [$this->conversation, null, $this->atendimento], 'Escolha a etapa, o atendente ou os dois'],
    'the stage of the ai' => [fn () => [$this->conversation, null, Stage::factory()->handledByAi()->create()], 'Não é possível transferir para a etapa da IA'],
    'an inactive stage' => [fn () => [$this->conversation, null, Stage::factory()->inactive()->create()], 'Esta etapa está inativa'],
    'only the current attendant' => [fn () => [$this->conversation, $this->aliah, null], 'A conversa já está com este atendente'],
    'a conversation with the ai' => [fn () => [Conversation::factory()->for(Stage::factory()->handledByAi())->create(), $this->ingrid, null], 'Esta conversa não pode ser transferida'],
    'a closed conversation' => [fn () => [Conversation::factory()->for($this->atendimento)->assignedTo($this->aliah)->closed()->create(), $this->ingrid, $this->logistica], 'Esta conversa não pode ser transferida'],
]);
