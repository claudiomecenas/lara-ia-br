<?php

namespace App\Observers;

use App\Models\Conversation;
use App\Support\Realtime;

class ConversationObserver
{
    public function saved(Conversation $conversation): void
    {
        Realtime::conversationChanged($conversation);
    }

    public function deleted(Conversation $conversation): void
    {
        Realtime::conversationChanged($conversation);
    }
}
