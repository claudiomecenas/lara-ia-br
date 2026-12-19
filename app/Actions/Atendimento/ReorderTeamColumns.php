<?php

namespace App\Actions\Atendimento;

use App\Support\Realtime;
use App\Support\TeamBoardOrder;
use Illuminate\Support\Facades\DB;

class ReorderTeamColumns
{
    /**
     * Place a column of the team view of the board right before another one, or after all of them.
     * A column is a person (the user id as the key), the unassigned conversations or the AI's, and
     * every one of them moves. The order is one for the whole team, like the order of the stages:
     * every column gets a position, also of who has no column today, so the place holds when the
     * person shows up again.
     */
    public function handle(string $column, ?string $before = null): void
    {
        if ($column === $before) {
            return;
        }

        DB::transaction(function () use ($column, $before): void {
            $keys = TeamBoardOrder::keys(lock: true);

            if (! in_array($column, $keys, true)) {
                return;
            }

            $keys = array_values(array_filter($keys, fn (string $key): bool => $key !== $column));
            $index = $before === null ? false : array_search($before, $keys, true);
            array_splice($keys, $index === false ? count($keys) : $index, 0, [$column]);

            TeamBoardOrder::store($keys);

            // Written in bulk, outside the models: the boards are told by hand, as when the stages move.
            Realtime::stagesChanged();
        });
    }
}
