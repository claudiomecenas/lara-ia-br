<?php

namespace App\Actions\Ai;

use App\Enums\AiStopReason;
use App\Jobs\HandOffOpenAiConversations;
use App\Models\Conversation;
use App\Support\TenantSettings;
use Illuminate\Support\Facades\DB;

/**
 * Turns off the AI of the started company and queues the handoff of the open conversations it has. Who may call
 * it is decided by the policy, in the page.
 */
class TurnAiOff
{
    /**
     * @return int how many conversations go to the team
     */
    public function handle(): int
    {
        return DB::transaction(function (): int {
            TenantSettings::setAiEnabled(false);

            HandOffOpenAiConversations::dispatch(AiStopReason::Disabled)->afterCommit();

            return Conversation::query()->openWithAi()->count();
        });
    }
}
