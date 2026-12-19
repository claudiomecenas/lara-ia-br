<?php

namespace App\Actions\Atendimento;

use App\Models\Conversation;

class MarkConversationAsRead
{
    public function handle(Conversation $conversation): void
    {
        if ($conversation->unread_count === 0) {
            return;
        }

        $conversation->forceFill(['unread_count' => 0])->save();
    }
}
