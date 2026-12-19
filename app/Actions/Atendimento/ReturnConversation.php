<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReturnConversation
{
    use LocksConversation;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    public function handle(Conversation $conversation, User $actor): void
    {
        DB::transaction(function () use ($conversation, $actor): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen() || $locked->assigned_user_id === null) {
                throw new ConversationActionNotAllowed('A conversa não tem atendente');
            }

            $locked->forceFill(['assigned_user_id' => null])->save();
            $this->recordEvent->handle($locked, "{$actor->name} devolveu a conversa para Pendentes");
        });

        $conversation->refresh();
    }
}
