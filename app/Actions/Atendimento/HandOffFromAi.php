<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\HarvestsEmailsAfterCommit;
use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Enums\SimulationOutcome;
use App\Events\ConversationHandedOff;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Stage;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;

class HandOffFromAi
{
    use HarvestsEmailsAfterCommit;
    use LocksConversation;

    public function __construct(
        private MoveConversation $moveConversation,
        private RecordConversationEvent $recordEvent,
        private FinishSimulation $finishSimulation,
    ) {}

    /**
     * Move a conversation from the AI stage to the stage that receives AI handoffs, unassigned, with the AI's summary as an internal note.
     */
    public function handle(Conversation $conversation, string $summary, string $aiName): void
    {
        DB::transaction(function () use ($conversation, $summary, $aiName): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen() || ! $locked->isHandledByAi()) {
                throw new ConversationActionNotAllowed('A conversa não está com a IA');
            }

            $humanStage = Stage::aiHandoffStage()
                ?? throw new ConversationActionNotAllowed('Nenhuma etapa de atendimento humano ativa');

            $this->moveConversation->handle($locked, $humanStage, PHP_INT_MAX);
            // The lead now waits for a person, even right after the last message of the AI.
            $locked->forceFill(['assigned_user_id' => null, 'unread_count' => 0, 'handed_off_at' => now(), 'awaiting_reply_since' => $locked->awaiting_reply_since ?? now()])->save();

            $locked->messages()->create([
                'type' => MessageType::Note,
                'kind' => MessageKind::Text,
                'user_id' => null,
                'sender_name' => $aiName,
                'body' => $summary,
                'wamid' => null,
                'reply_to_message_id' => null,
                'media_path' => null,
                'media_mime' => null,
                'meta' => null,
            ]);

            $this->recordEvent->handle($locked, "{$aiName} transferiu a conversa para {$humanStage->name}");

            $this->harvestEmailsAfterCommit($locked);

            if (! $locked->is_simulation) {
                Realtime::send(new ConversationHandedOff($locked->id, $locked->contact->name, $humanStage->name, $aiName, $humanStage->id, $humanStage->users()->exists()));
            }
        });

        $conversation->refresh();

        if ($conversation->is_simulation) {
            $simulation = $conversation->simulation()->first();

            if ($simulation?->isOpen()) {
                $this->finishSimulation->handle($simulation, SimulationOutcome::Handoff);
            }
        }
    }
}
