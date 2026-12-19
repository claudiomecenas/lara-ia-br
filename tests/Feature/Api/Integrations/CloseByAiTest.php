<?php

use App\Enums\MessageType;
use App\Enums\SimulationOutcome;
use App\Events\ConversationClosedByAi;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Simulation;
use App\Models\Stage;
use App\Support\AiClosureCounter;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    config([
        'services.n8n.secret' => 'segredo-n8n',
        'services.n8n.ai_name' => 'Zeta',
        'services.n8n.closing_reasons' => ['price' => 'Preço', 'disrespect' => 'Desrespeito', 'no_reply' => 'Sem resposta', 'other' => 'Outro'],
    ]);
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    ClosingReason::factory()->create(['name' => 'Preço']);
    $this->post = fn (int $id, array $data) => $this->postJson("/api/integrations/conversations/{$id}/close", $data, integrationHeaders());
});

it('closes the conversation with the reason and the summary', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    $response = ($this->post)($conversation->id, ['reason' => 'price', 'summary' => 'Cliente insistiu em preço baixo'])->assertOk();

    $response->assertJsonPath('conversation.id', $conversation->id)
        ->assertJsonPath('conversation.with_ai', false)
        ->assertJsonPath('conversation.closed', true)
        ->assertJsonPath('conversation.closing_reason', 'Preço');
    expect($response->json())->not->toHaveKey('history');

    $note = $conversation->messages()->where('type', MessageType::Note)->first();
    expect($note->sender_name)->toBe('Zeta')
        ->and($note->body)->toContain('preço baixo')
        ->and($conversation->refresh()->isOpen())->toBeFalse();
});

it('answers 409 when the conversation is closed or with a human', function () {
    $closed = Conversation::factory()->for($this->sdr)->closed()->create();
    $human = Conversation::factory()->for($this->atendimento)->create();

    ($this->post)($closed->id, ['reason' => 'price', 'summary' => 'Resumo'])->assertStatus(409)->assertJsonPath('message', 'A conversa não está com a IA');
    ($this->post)($human->id, ['reason' => 'price', 'summary' => 'Resumo'])->assertStatus(409)->assertJsonPath('message', 'A conversa não está com a IA');
});

it('rejects no_reply, unknown reasons and a missing summary', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    ($this->post)($conversation->id, ['reason' => 'no_reply', 'summary' => 'Resumo'])->assertUnprocessable()->assertJsonPath('message', 'Motivo inválido.');
    ($this->post)($conversation->id, ['reason' => 'x', 'summary' => 'Resumo'])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    ($this->post)($conversation->id, ['summary' => 'Resumo'])->assertUnprocessable()->assertJsonPath('message', 'Informe o motivo do fechamento.');
    ($this->post)($conversation->id, ['reason' => 'price'])->assertUnprocessable()->assertJsonPath('message', 'Informe o resumo do atendimento.');
    expect($conversation->refresh()->isOpen())->toBeTrue();
});

it('rejects a summary longer than 2000 characters with 422', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    ($this->post)($conversation->id, ['reason' => 'price', 'summary' => str_repeat('a', 2001)])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'O resumo pode ter no máximo 2000 caracteres.');
    expect($conversation->refresh()->isOpen())->toBeTrue();
});

it('answers 404 for an unknown conversation', function () {
    ($this->post)(999999, ['reason' => 'price', 'summary' => 'Resumo'])->assertNotFound();
});

it('answers 401 without the secret', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    $this->postJson("/api/integrations/conversations/{$conversation->id}/close", ['reason' => 'price', 'summary' => 'Resumo'])->assertUnauthorized();
});

it('closes a simulated conversation and finishes the simulation without alerting the team', function () {
    Event::fake([ConversationClosedByAi::class]);
    $simulation = Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation()),
    ]);

    ($this->post)($simulation->conversation_id, ['reason' => 'price', 'summary' => 'Cliente insistiu em preço baixo'])->assertOk()
        ->assertJsonPath('conversation.closed', true);

    expect($simulation->refresh()->outcome)->toBe(SimulationOutcome::Closed)
        ->and($simulation->closing_reason)->toBe('Preço')
        ->and(AiClosureCounter::count())->toBe(0);
    Event::assertNotDispatched(ConversationClosedByAi::class);
});
