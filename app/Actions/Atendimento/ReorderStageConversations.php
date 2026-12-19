<?php

namespace App\Actions\Atendimento;

use App\Models\Conversation;
use App\Models\Stage;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;

class ReorderStageConversations
{
    /**
     * Make the given order the manual order of a stage: the board of who dragged showed the
     * cards sorted another way, and the card must stay where it was dropped. Ids that are not
     * open conversations of the stage are ignored; the open ones missing from the list keep
     * their order at the end (someone moved a card meanwhile).
     *
     * @param  array<int, int>  $conversationIds
     */
    public function handle(Stage $stage, array $conversationIds): void
    {
        DB::transaction(function () use ($stage, $conversationIds): void {
            $current = Conversation::query()
                ->open()
                ->where('stage_id', $stage->id)
                ->ordered()
                ->lockForUpdate()
                ->get(['id', 'position'])
                ->pluck('position', 'id')
                ->all();

            $ordered = array_values(array_unique(array_filter($conversationIds, fn (int $id): bool => array_key_exists($id, $current))));
            $ordered = array_map(intval(...), [...$ordered, ...array_values(array_diff(array_keys($current), $ordered))]);

            $moved = null;

            foreach ($ordered as $position => $id) {
                if ($current[$id] !== $position) {
                    Conversation::query()->whereKey($id)->update(['position' => $position]);
                    $moved ??= $id;
                }
            }

            // One notice refreshes every board; one per card would make each screen reload N times.
            if ($moved !== null) {
                Realtime::conversationChanged($moved);
            }
        });
    }
}
