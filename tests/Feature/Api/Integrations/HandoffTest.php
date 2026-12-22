<?php

use App\Enums\MessageType;
use App\Enums\SimulationOutcome;
use App\Events\ConversationHandedOff;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Simulation;
use App\Models\Stage;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    useIntegrationSecret();
    useAiConfiguration(['name' => 'Zeta']);
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->post = fn (int $id, array $data) => $this->postJson("/api/integrations/conversations/{$id}/handoff", $data, integrationHeaders());
});

it('moves the conversation to the human stage with the summary as a note', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    $response = ($this->post)($conversation->id, ['summary' => "RESUMO DO ATENDIMENTO\nCliente quer orçamento"])->assertOk();

    $response->assertJsonPath('conversation.id', $conversation->id)
        ->assertJsonPath('conversation.with_ai', false)
        ->assertJsonPath('conversation.stage', 'ATENDIMENTO')
        ->assertJsonPath('conversation.returning', false);
    expect($response->json())->not->toHaveKey('history');

    $conversation->refresh();
    expect($conversation->isPending())->toBeTrue()
        ->and($conversation->messages()->where('type', MessageType::Note)->value('sender_name'))->toBe('Zeta')
        ->and($conversation->messages()->where('type', MessageType::Note)->value('body'))->toContain('Cliente quer orçamento')
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))->toBe('Zeta transferiu a conversa para ATENDIMENTO');
});

it('moves the conversation to the stage chosen in the configuration of the AI', function () {
    $followUp = Stage::factory()->create(['name' => 'FOLLOW UP', 'position' => 2]);
    $this->atendimento->update(['receives_ai_handoff' => true]);
    useAiConfiguration(['handoffStageId' => $followUp->id]);
    $conversation = Conversation::factory()->for($this->sdr)->create();

    ($this->post)($conversation->id, ['summary' => 'Resumo'])->assertOk()->assertJsonPath('conversation.stage', 'FOLLOW UP');

    expect($conversation->refresh()->stage_id)->toBe($followUp->id);
});

it('follows the marked stage when the chosen one no longer serves', function (Closure $change) {
    $chosen = Stage::factory()->create(['name' => 'FOLLOW UP', 'position' => 2]);
    $marked = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 3, 'receives_ai_handoff' => true]);
    useAiConfiguration(['handoffStageId' => $chosen->id]);
    $change($chosen);
    $conversation = Conversation::factory()->for($this->sdr)->create();

    ($this->post)($conversation->id, ['summary' => 'Resumo'])->assertOk()->assertJsonPath('conversation.stage', 'LOGISTICA');

    expect($conversation->refresh()->stage_id)->toBe($marked->id);
})->with([
    'inactive' => [fn (Stage $stage) => $stage->update(['is_active' => false])],
    'given to the AI' => [fn (Stage $stage) => $stage->update(['handled_by_ai' => true])],
    'deleted' => [fn (Stage $stage) => $stage->delete()],
]);

it('answers 404 for an unknown conversation', function () {
    ($this->post)(999999, ['summary' => 'Resumo'])->assertNotFound();
});

it('answers 409 when the conversation is closed, with a human, or there is no human stage', function () {
    $closed = Conversation::factory()->for($this->sdr)->closed()->create();
    $human = Conversation::factory()->for($this->atendimento)->create();

    ($this->post)($closed->id, ['summary' => 'Resumo'])->assertStatus(409)->assertJsonPath('message', 'A conversa não está com a IA');
    ($this->post)($human->id, ['summary' => 'Resumo'])->assertStatus(409)->assertJsonPath('message', 'A conversa não está com a IA');

    $this->atendimento->update(['is_active' => false]);
    $withAi = Conversation::factory()->for($this->sdr)->create();
    ($this->post)($withAi->id, ['summary' => 'Resumo'])->assertStatus(409)->assertJsonPath('message', 'Nenhuma etapa de atendimento humano ativa');
    expect($withAi->refresh()->stage_id)->toBe($this->sdr->id);
});

it('validates the summary in portuguese', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    ($this->post)($conversation->id, [])->assertUnprocessable()->assertJsonPath('message', 'Informe o resumo do atendimento.');
    ($this->post)($conversation->id, ['summary' => '   '])->assertUnprocessable()->assertJsonValidationErrors(['summary']);
    ($this->post)($conversation->id, ['summary' => str_repeat('a', 4001)])->assertUnprocessable()->assertJsonPath('message', 'O resumo pode ter no máximo 4000 caracteres.');
    expect($conversation->refresh()->stage_id)->toBe($this->sdr->id);
});

it('hands off a simulated conversation and finishes the simulation without alerting the team', function () {
    Event::fake([ConversationHandedOff::class]);
    $simulation = Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation()),
    ]);

    ($this->post)($simulation->conversation_id, ['summary' => 'Lead: Ana (novo)'])->assertOk()
        ->assertJsonPath('conversation.stage', 'ATENDIMENTO');

    expect($simulation->refresh()->outcome)->toBe(SimulationOutcome::Handoff)
        ->and($simulation->finished_at)->not->toBeNull();
    Event::assertNotDispatched(ConversationHandedOff::class);
});
