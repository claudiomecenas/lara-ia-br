<?php

namespace App\Actions\Atendimento;

use App\Enums\StageSort;
use App\Models\Stage;
use App\Models\User;

class SetStageSort
{
    /**
     * Store how the user orders the cards of a stage. A personal preference: no lock, no event,
     * nothing sent to the others. "Espera por resposta" is the default, so it is stored as nothing.
     */
    public function handle(User $user, Stage $stage, StageSort $sort): void
    {
        $sorts = $user->refresh()->stage_sorts ?? [];
        unset($sorts[$stage->id]);

        if ($sort !== StageSort::Awaiting) {
            $sorts[$stage->id] = $sort->value;
        }

        $user->forceFill(['stage_sorts' => $sorts === [] ? null : $sorts])->save();
    }
}
