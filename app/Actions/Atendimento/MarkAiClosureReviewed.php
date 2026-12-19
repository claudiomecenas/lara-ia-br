<?php

namespace App\Actions\Atendimento;

use App\Models\Conversation;

class MarkAiClosureReviewed
{
    public function handle(Conversation $conversation): void
    {
        if (! $conversation->closed_by_ai || $conversation->ai_closure_reviewed_at !== null) {
            return;
        }

        $conversation->forceFill(['ai_closure_reviewed_at' => now()])->save();
    }
}
