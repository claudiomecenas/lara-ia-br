<?php

namespace App\Actions\Atendimento;

use App\Models\Stage;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;

class ReorderStages
{
    /**
     * Place an active stage at the given zero-based position among the active stages,
     * then resequence all stages (active first, inactive after).
     */
    public function handle(Stage $stage, int $position): void
    {
        if (! $stage->is_active) {
            return;
        }

        DB::transaction(function () use ($stage, $position): void {
            $activeIds = $this->idsOrdered(active: true, except: $stage->id);
            $index = max(0, min($position, count($activeIds)));
            array_splice($activeIds, $index, 0, [$stage->id]);

            $inactiveIds = $this->idsOrdered(active: false, except: $stage->id);

            foreach ([...$activeIds, ...$inactiveIds] as $newPosition => $id) {
                Stage::query()->whereKey($id)->update(['position' => $newPosition]);
            }

            Realtime::stagesChanged();
        });
    }

    /**
     * @return list<int>
     */
    private function idsOrdered(bool $active, int $except): array
    {
        $ids = Stage::query()
            ->where('is_active', $active)
            ->whereKeyNot($except)
            ->ordered()
            ->pluck('id')
            ->all();

        return array_values(array_map(intval(...), $ids));
    }
}
