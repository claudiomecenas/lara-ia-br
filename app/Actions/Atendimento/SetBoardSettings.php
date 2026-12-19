<?php

namespace App\Actions\Atendimento;

use App\Enums\BoardView;
use App\Enums\StageSort;
use App\Models\User;
use InvalidArgumentException;

class SetBoardSettings
{
    /**
     * Store the board preferences of the user: the view and the order of the team view. A null argument
     * leaves that setting as it is. A personal preference: no lock, no event. The defaults ("Por etapas",
     * "Espera por resposta") are stored as nothing.
     */
    public function handle(User $user, ?BoardView $view = null, ?StageSort $teamSort = null): void
    {
        if ($teamSort === StageSort::Manual) {
            throw new InvalidArgumentException('A ordem manual não existe na visão por time.');
        }

        $settings = $user->refresh()->board_settings ?? [];

        if ($view !== null) {
            unset($settings['view']);

            if ($view !== BoardView::Stages) {
                $settings['view'] = $view->value;
            }
        }

        if ($teamSort !== null) {
            unset($settings['team_sort']);

            if ($teamSort !== StageSort::Awaiting) {
                $settings['team_sort'] = $teamSort->value;
            }
        }

        $user->forceFill(['board_settings' => $settings === [] ? null : $settings])->save();
    }
}
