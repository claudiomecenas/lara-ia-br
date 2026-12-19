<?php

namespace App\Actions\Atendimento;

use App\Models\Conversation;
use App\Models\Stage;
use Illuminate\Support\Facades\DB;

class MoveConversation
{
    /**
     * Move an open conversation to the given zero-based position inside the target stage,
     * resequencing the positions of the source and target stages.
     */
    public function handle(Conversation $conversation, Stage $targetStage, int $position): void
    {
        if (! $conversation->isOpen()) {
            return;
        }

        DB::transaction(function () use ($conversation, $targetStage, $position): void {
            $sourceStageId = $conversation->stage_id;

            if ($sourceStageId !== $targetStage->id) {
                $this->resequence($sourceStageId, except: $conversation->id);
            }

            $targetIds = $this->openIdsOrdered($targetStage->id, except: $conversation->id);
            $index = max(0, min($position, count($targetIds)));
            array_splice($targetIds, $index, 0, [$conversation->id]);

            $conversation->forceFill(['stage_id' => $targetStage->id, 'position' => $index])->save();

            $this->applyPositions($targetIds);
        });
    }

    private function resequence(int $stageId, int $except): void
    {
        $this->applyPositions($this->openIdsOrdered($stageId, $except));
    }

    /**
     * @return list<int>
     */
    private function openIdsOrdered(int $stageId, int $except): array
    {
        $ids = Conversation::query()
            ->open()
            ->where('stage_id', $stageId)
            ->whereKeyNot($except)
            ->ordered()
            ->pluck('id')
            ->all();

        return array_values(array_map(intval(...), $ids));
    }

    /**
     * @param  list<int>  $orderedIds
     */
    private function applyPositions(array $orderedIds): void
    {
        foreach ($orderedIds as $index => $id) {
            Conversation::query()->whereKey($id)->update(['position' => $index]);
        }
    }
}
