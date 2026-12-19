<?php

namespace App\Actions\Atendimento\Concerns;

use App\Actions\Contacts\HarvestEmailsFromConversation;
use App\Models\Conversation;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs the email harvest once the surrounding transaction commits. A rollback skips it,
 * and nothing the harvest does (even failing to be built) can reach the caller of a transfer.
 */
trait HarvestsEmailsAfterCommit
{
    protected function harvestEmailsAfterCommit(Conversation $conversation): void
    {
        DB::afterCommit(function () use ($conversation): void {
            try {
                app(HarvestEmailsFromConversation::class)->handle($conversation);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
