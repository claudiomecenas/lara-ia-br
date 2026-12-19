<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AcceptConversation
{
    use LocksConversation;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    public function handle(Conversation $conversation, User $user): void
    {
        DB::transaction(function () use ($conversation, $user): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isPending()) {
                throw new ConversationActionNotAllowed('Só conversas pendentes podem ser aceitas');
            }

            $locked->forceFill(['assigned_user_id' => $user->id])->save();
            $this->recordEvent->handle($locked, "{$user->name} aceitou o atendimento");
        });

        $conversation->refresh();
    }
}
