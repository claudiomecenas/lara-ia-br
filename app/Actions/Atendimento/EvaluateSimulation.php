<?php

namespace App\Actions\Atendimento;

use App\Enums\SimulationVerdict;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Simulation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class EvaluateSimulation
{
    public const int COMMENT_MAX = 1000;

    /**
     * Quem testou dá o veredito sobre a Bela numa simulação já encerrada, uma única vez.
     */
    public function handle(Simulation $simulation, User $user, SimulationVerdict $verdict, ?string $comment): Simulation
    {
        $comment = trim((string) $comment);

        if (mb_strlen($comment) > self::COMMENT_MAX) {
            throw new ConversationActionNotAllowed('O comentário pode ter no máximo '.self::COMMENT_MAX.' caracteres');
        }

        DB::transaction(function () use ($simulation, $user, $verdict, $comment): void {
            $locked = Simulation::query()->lockForUpdate()->findOrFail($simulation->id);

            if ($locked->isOpen()) {
                throw new ConversationActionNotAllowed('Encerre a simulação antes de avaliar');
            }

            if ($locked->isEvaluated()) {
                throw new ConversationActionNotAllowed('A simulação já foi avaliada');
            }

            if ($user->id !== $locked->user_id) {
                throw new ConversationActionNotAllowed('Só quem testou pode avaliar');
            }

            $locked->forceFill([
                'verdict' => $verdict,
                'comment' => $comment === '' ? null : $comment,
            ])->save();
        });

        return $simulation->refresh();
    }
}
