<?php

namespace App\Console\Commands;

use App\Actions\Atendimento\CloseConversationByAi;
use App\Enums\DeliveryStatus;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Support\Ai\AiSettings;
use App\Support\AiClosingReasons;
use App\Support\LocalTime;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:close-silent')]
#[Description('Fecha como "Sem resposta" as conversas da IA em que o lead parou de responder')]
class CloseSilentAiConversations extends Command
{
    public function handle(CloseConversationByAi $close): int
    {
        $ai = AiSettings::current();
        $limit = now()->utc()->subHours($ai->silenceHours);
        $timezone = LocalTime::timezone();
        $aiName = $ai->name;
        $closed = 0;

        try {
            AiClosingReasons::resolve(AiClosingReasons::NO_REPLY);
        } catch (ConversationActionNotAllowed $e) {
            report($e);
            $this->error('Motivo "Sem resposta" indisponível: '.$e->getMessage());

            return self::FAILURE;
        }

        Conversation::query()
            ->open()
            ->whereHas('stage', fn ($stage) => $stage->where('handled_by_ai', true))
            ->where('last_message_at', '<', $limit)
            ->eachById(function (Conversation $conversation) use ($close, $limit, $timezone, $aiName, &$closed): void {
                $last = $conversation->messages()
                    ->whereIn('type', [MessageType::Inbound, MessageType::Outbound, MessageType::Ai])
                    ->latest('created_at')
                    ->latest('id')
                    ->first();

                if ($last === null || $last->type !== MessageType::Ai || $last->created_at->greaterThanOrEqualTo($limit)) {
                    return;
                }

                // A reply that failed or never left did not reach the lead: the silence is not theirs, so the
                // conversation stays open for the team, who the watcher already warned.
                if (in_array($last->delivery_status, [DeliveryStatus::Failed, DeliveryStatus::Pending], true)) {
                    return;
                }

                $summary = sprintf(
                    'Lead parou de responder em %s após %s da IA. Último assunto: %s',
                    $last->created_at->setTimezone($timezone)->format('d/m H:i'),
                    ($count = $conversation->aiMessagesCount()) === 1 ? '1 mensagem' : "{$count} mensagens",
                    $conversation->last_message_preview ?? '-',
                );

                try {
                    $close->handle($conversation, 'no_reply', $summary, $aiName, needsReview: false);
                    $closed++;
                } catch (ConversationActionNotAllowed) {
                    // Changed under us (closed or moved); skip it.
                }
            });

        $this->line("Fechadas: {$closed}");

        return self::SUCCESS;
    }
}
