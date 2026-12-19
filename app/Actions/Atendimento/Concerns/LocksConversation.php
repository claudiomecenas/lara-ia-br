<?php

namespace App\Actions\Atendimento\Concerns;

use App\Models\Conversation;

trait LocksConversation
{
    /**
     * Re-read the conversation with a row lock. Call inside a database transaction.
     * Simulated conversations are included: the Bela simulator runs the same Actions.
     */
    protected function lockConversation(Conversation $conversation): Conversation
    {
        return Conversation::withSimulations()->lockForUpdate()->findOrFail($conversation->id);
    }
}
