<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\SimulationOutcome;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Simulation;
use App\Models\User;
use App\Support\AiClosingReasons;
use Illuminate\Support\Facades\DB;

class FinishSimulation
{
    use LocksConversation;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    /**
     * Encerra uma simulação com o desfecho. Abandonada com a conversa ainda aberta, a conversa
     * simulada é fechada com o motivo "Outro"; a equipe não é avisada de nada.
     */
    public function handle(Simulation $simulation, SimulationOutcome $outcome, ?string $closingReason = null, ?User $by = null): Simulation
    {
        DB::transaction(function () use ($simulation, $outcome, $closingReason, $by): void {
            $conversation = $this->lockConversation($simulation->conversation()->firstOrFail());
            $locked = Simulation::query()->lockForUpdate()->findOrFail($simulation->id);

            if (! $locked->isOpen()) {
                throw new ConversationActionNotAllowed('A simulação já terminou');
            }

            if ($outcome === SimulationOutcome::Abandoned && $conversation->isOpen()) {
                $conversation->forceFill([
                    'closed_at' => now(),
                    'closing_reason_id' => AiClosingReasons::resolve('other')->id,
                    'closed_by_user_id' => $by?->id,
                    'summary' => $by === null ? 'Simulação abandonada' : "Simulação encerrada por {$by->name}",
                    'unread_count' => 0,
                    'handed_off_at' => null,
                ])->save();

                $this->recordEvent->handle($conversation, 'Simulação encerrada');
            }

            $locked->forceFill([
                'outcome' => $outcome,
                'closing_reason' => $closingReason,
                'ai_messages' => $conversation->aiMessagesCount(),
                'finished_at' => now(),
            ])->save();
        });

        return $simulation->refresh();
    }
}
