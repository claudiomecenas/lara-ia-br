<?php

use App\Actions\Atendimento\HandOffFromAi;
use App\Actions\Atendimento\TakeOverFromAi;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

beforeEach(function () {
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
});

it('lets an attendant take a conversation over from the ai', function () {
    $user = User::factory()->create(['name' => 'Aliah']);
    Conversation::factory()->for($this->atendimento)->create();
    $conversation = Conversation::factory()->for($this->sdr)->create();

    app(TakeOverFromAi::class)->handle($conversation, $user);

    expect($conversation->stage_id)->toBe($this->atendimento->id)
        ->and($conversation->position)->toBe(1)
        ->and($conversation->assigned_user_id)->toBe($user->id)
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))
        ->toBe('Aliah iniciou o atendimento humano');
});

it('refuses to take over a conversation that is not with the ai', function () {
    $conversation = Conversation::factory()->for($this->atendimento)->create();

    app(TakeOverFromAi::class)->handle($conversation, User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'A conversa não está com a IA');

it('fails to take over when there is no active human stage', function () {
    $this->atendimento->update(['is_active' => false]);
    $conversation = Conversation::factory()->for($this->sdr)->create();

    app(TakeOverFromAi::class)->handle($conversation, User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'Nenhuma etapa de atendimento humano ativa');

it('hands a conversation off from the ai to the first human stage as pending', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    app(HandOffFromAi::class)->handle($conversation, "RESUMO DO ATENDIMENTO\nCliente quer orçamento", 'Bela');

    expect($conversation->stage_id)->toBe($this->atendimento->id)
        ->and($conversation->isPending())->toBeTrue();

    $note = $conversation->messages()->where('type', MessageType::Note)->firstOrFail();
    expect($note->sender_name)->toBe('Bela')
        ->and($note->body)->toContain('RESUMO DO ATENDIMENTO')
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))
        ->toBe('Bela transferiu a conversa para ATENDIMENTO');
});

it('refuses to hand off a conversation that is not with the ai', function () {
    $conversation = Conversation::factory()->for($this->atendimento)->create();

    app(HandOffFromAi::class)->handle($conversation, 'Resumo', 'Bela');
})->throws(ConversationActionNotAllowed::class, 'A conversa não está com a IA');

it('hands off to the stage marked to receive the ai handoff, even when it is not the first human stage', function () {
    $this->atendimento->update(['position' => 2, 'receives_ai_handoff' => true]);
    Stage::factory()->create(['name' => 'FOLLOW UP', 'position' => 1]);
    $conversation = Conversation::factory()->for($this->sdr)->create();

    app(HandOffFromAi::class)->handle($conversation, 'Resumo', 'Bela');

    expect($conversation->stage_id)->toBe($this->atendimento->id)
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))
        ->toBe('Bela transferiu a conversa para ATENDIMENTO');
});

it('takes over into the stage marked to receive the ai handoff', function () {
    $this->atendimento->update(['position' => 2, 'receives_ai_handoff' => true]);
    Stage::factory()->create(['name' => 'FOLLOW UP', 'position' => 1]);
    $conversation = Conversation::factory()->for($this->sdr)->create();

    app(TakeOverFromAi::class)->handle($conversation, User::factory()->create());

    expect($conversation->stage_id)->toBe($this->atendimento->id);
});
