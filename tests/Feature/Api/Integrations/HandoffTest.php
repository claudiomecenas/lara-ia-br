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
    config(['services.n8n.secret' => 'segredo-n8n', 'services.n8n.ai_name' => 'Bela']);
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
        ->and($conversation->messages()->where('type', MessageType::Note)->value('sender_name'))->toBe('Bela')
        ->and($conversation->messages()->where('type', MessageType::Note)->value('body'))->toContain('Cliente quer orçamento')
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))->toBe('Bela transferiu a conversa para ATENDIMENTO');
});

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
