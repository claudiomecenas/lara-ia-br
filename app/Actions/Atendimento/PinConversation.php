<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PinConversation
{
    use LocksConversation;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    /**
     * Pins the card on top of its board column, for the whole team, whatever order each person
     * picked. It is not activity: nothing about the wait for a reply or the unread count changes.
     */
    public function handle(Conversation $conversation, User $actor): void
    {
        DB::transaction(function () use ($conversation, $actor): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen()) {
                throw new ConversationActionNotAllowed('A conversa já está fechada');
            }

            if ($locked->isPinned()) {
                throw new ConversationActionNotAllowed('A conversa já está fixada');
            }

            $locked->forceFill(['pinned_at' => now(), 'pinned_by_user_id' => $actor->id])->save();

            $this->recordEvent->handle($locked, "{$actor->name} fixou a conversa");
        });

        $conversation->refresh();
    }
}
