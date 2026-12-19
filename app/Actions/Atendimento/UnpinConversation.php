<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UnpinConversation
{
    use LocksConversation;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    /**
     * Only who pinned takes the pin off (owner's rule); the policy also lets the Super Admin, and
     * anyone when who pinned no longer exists, so a card never stays pinned for good.
     */
    public function handle(Conversation $conversation, User $actor): void
    {
        DB::transaction(function () use ($conversation, $actor): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isPinned()) {
                throw new ConversationActionNotAllowed('A conversa não está fixada');
            }

            if ($actor->cannot('unpin', $locked)) {
                throw new ConversationActionNotAllowed('Só quem fixou pode desafixar');
            }

            $locked->forceFill(['pinned_at' => null, 'pinned_by_user_id' => null])->save();

            $this->recordEvent->handle($locked, "{$actor->name} desafixou a conversa");
        });

        $conversation->refresh();
    }
}
