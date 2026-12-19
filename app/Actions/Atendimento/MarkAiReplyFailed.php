<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Models\Conversation;
use Illuminate\Support\Facades\DB;

class MarkAiReplyFailed
{
    use LocksConversation;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    /**
     * Marks that the Bela left the lead without a reply. Checks the conditions again on the locked row and
     * returns false, without an exception, when they no longer hold: bela:watch-replies just skips it.
     */
    public function handle(Conversation $conversation): bool
    {
        return DB::transaction(function () use ($conversation): bool {
            $locked = $this->lockConversation($conversation);

            if (! Conversation::query()->whereKey($locked->id)->awaitingAiReplyTooLong()->exists()) {
                return false;
            }

            $locked->forceFill(['ai_reply_failed_at' => now()])->save();

            $minutes = max(1, (int) config('services.bela.reply_alert_minutes'));
            $aiName = (string) config('services.n8n.ai_name');
            $this->recordEvent->handle($locked, "A {$aiName} não respondeu ao lead há mais de {$minutes} minutos");

            return true;
        });
    }
}
