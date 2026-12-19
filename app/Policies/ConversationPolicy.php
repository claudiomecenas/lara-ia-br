<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy extends RecordPolicy
{
    /**
     * Only who pinned the card unpins it. A pin left by someone who no longer exists is anyone's.
     */
    public function unpin(User $user, Conversation $conversation): bool
    {
        return $conversation->pinned_by_user_id === null || $conversation->pinned_by_user_id === $user->id;
    }

    /**
     * "Fazer a Bela responder": anyone in the panel, like "Iniciar atendimento".
     */
    public function requestAiReply(User $user, Conversation $conversation): bool
    {
        return true;
    }
}
