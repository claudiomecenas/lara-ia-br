<?php

use App\Actions\Atendimento\CloseConversation;
use App\Actions\Atendimento\MoveConversation;
use App\Actions\Atendimento\ReceiveWhatsappMessage;
use App\Actions\Atendimento\SendAgentMessage;
use App\Actions\Atendimento\SendSimulatedLeadMessage;
use App\Actions\Atendimento\StartSimulation;
use App\Actions\Atendimento\TransferConversation;
use App\Enums\AiStopReason;
use App\Enums\SimulationMode;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Filament\Pages\Atendimento;
use App\Livewire\Chat\ConversationThread;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use App\Services\N8n\N8nClient;
use App\Support\Ai\AiAvailability;
use App\Support\InboundWhatsappMessage;
use Livewire\Livewire;
use Tests\Support\FakeN8nClient;

const MOVE_REFUSED = 'A IA está parada: não é possível mover a conversa para a etapa da IA';

beforeEach(function () {
    turnAiOff();
    useWhatsappAppSecret();
    $this->n8n = new FakeN8nClient;
    app()->instance(N8nClient::class, $this->n8n);
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->followUp = Stage::factory()->create(['name' => 'FOLLOW UP', 'position' => 2, 'receives_ai_handoff' => true]);
});

/**
 * One text of a lead who never wrote before, as Meta sends it.
 *
 * @return array<string, mixed>
 */
function firstTextOfALead(): array
{
    return [
        'messaging_product' => 'whatsapp',
        'contacts' => [['profile' => ['name' => 'Mariana'], 'wa_id' => '5511999990000']],
        'messages' => [['from' => '5511999990000', 'id' => 'wamid.primeira', 'timestamp' => '1760000000', 'type' => 'text', 'text' => ['body' => 'Oi']]],
    ];
}

it('knows whether the AI is stopped and why', function () {
    expect(AiAvailability::stopReason())->toBe(AiStopReason::Disabled)
        ->and(AiAvailability::isStopped())->toBeTrue();

    turnAiOn();

    expect(AiAvailability::stopReason())->toBeNull()
        ->and(AiAvailability::isStopped())->toBeFalse();
});

it('opens the conversation of a new lead in the first human stage, without calling the n8n', function () {
    signedMetaPost('/webhooks/whatsapp', metaWebhookEnvelope(firstTextOfALead()), 'seg-teste-456')->assertOk();

    $conversation = Conversation::query()->sole();

    expect($conversation->stage_id)->toBe($this->atendimento->id)
        ->and($conversation->isPending())->toBeTrue()
        ->and($conversation->unread_count)->toBe(1)
        ->and($this->n8n->calls())->toBe([]);
});

it('goes back to the stage of the AI for new leads once the AI is on again', function () {
    turnAiOn();

    signedMetaPost('/webhooks/whatsapp', metaWebhookEnvelope(firstTextOfALead()), 'seg-teste-456')->assertOk();

    expect(Conversation::query()->sole()->stage_id)->toBe($this->sdr->id)
        ->and($this->n8n->calls())->toHaveCount(1);
});

it('does not lose the message of a new lead when there is no human stage', function () {
    Stage::query()->where('handled_by_ai', false)->update(['is_active' => false]);

    $result = app(ReceiveWhatsappMessage::class)->handle(InboundWhatsappMessage::fromMeta(firstTextOfALead()['messages'][0], []));

    expect($result->conversation?->stage_id)->toBe($this->sdr->id);
});

it('refuses to move a conversation of the team to the stage of the AI', function () {
    $conversation = Conversation::factory()->for($this->atendimento)->create();

    expect(fn () => app(MoveConversation::class)->handle($conversation, $this->sdr, 0))
        ->toThrow(ConversationActionNotAllowed::class, MOVE_REFUSED)
        ->and($conversation->refresh()->stage_id)->toBe($this->atendimento->id);

    turnAiOn();
    app(MoveConversation::class)->handle($conversation, $this->sdr, 0);

    expect($conversation->refresh()->stage_id)->toBe($this->sdr->id);
});

it('still moves conversations between human stages, out of the stage of the AI and inside it', function () {
    $withTeam = Conversation::factory()->for($this->atendimento)->create();
    [$first, $second] = Conversation::factory()->for($this->sdr)->count(2)->create();

    app(MoveConversation::class)->handle($withTeam, $this->followUp, 0);
    app(MoveConversation::class)->handle($second, $this->sdr, 0);
    app(MoveConversation::class)->handle($first, $this->atendimento, 0);

    expect($withTeam->refresh()->stage_id)->toBe($this->followUp->id)
        ->and($second->refresh()->position)->toBe(0)
        ->and($first->refresh()->stage_id)->toBe($this->atendimento->id);
});

it('turns the refusal into a notice on the board and in the chat', function () {
    $me = loginAsAttendant();
    $conversation = Conversation::factory()->for($this->atendimento)->assignedTo($me)->create();

    Livewire::test(Atendimento::class)
        ->call('moveConversation', (string) $conversation->id, 0, (string) $this->sdr->id)
        ->assertNotified(MOVE_REFUSED);
    Livewire::test(Atendimento::class)
        ->call('moveConversationToStage', $conversation->id, $this->sdr->id)
        ->assertNotified(MOVE_REFUSED);
    Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])
        ->callAction('moveStage', data: ['stage_id' => $this->sdr->id])
        ->assertNotified(MOVE_REFUSED);

    expect($conversation->refresh()->stage_id)->toBe($this->atendimento->id);
});

it('keeps the simulator working with the AI off', function () {
    $simulation = app(StartSimulation::class)->handle(User::factory()->create(), SimulationMode::New);

    $message = app(SendSimulatedLeadMessage::class)->handle($simulation, 'Quero saber o preço');

    expect($this->n8n->calls())->toBe([['conversation_id' => $simulation->conversation_id, 'message_id' => $message->id]])
        ->and(Conversation::withSimulations()->findOrFail($simulation->conversation_id)->stage_id)->toBe($this->sdr->id);
});

it('never holds the team back: sending, transferring and closing work', function () {
    [$me, $colleague] = User::factory()->count(2)->create();
    $conversation = Conversation::factory()->for($this->atendimento)->assignedTo($me)->create();

    $message = app(SendAgentMessage::class)->handle($conversation, $me, 'Olá!');
    app(TransferConversation::class)->handle($conversation, $me, $colleague, $this->followUp);

    expect($message->exists)->toBeTrue()
        ->and($conversation->refresh()->stage_id)->toBe($this->followUp->id)
        ->and($conversation->assigned_user_id)->toBe($colleague->id);

    app(CloseConversation::class)->handle($conversation, $colleague, ClosingReason::factory()->create(), 'Resolvido');

    expect($conversation->refresh()->isOpen())->toBeFalse();
});
