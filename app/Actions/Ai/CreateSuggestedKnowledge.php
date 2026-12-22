<?php

namespace App\Actions\Ai;

use App\Enums\AiKnowledgeStatus;
use App\Models\AiKnowledge;
use App\Support\Ai\SegmentCatalog;
use App\Support\Ai\SuggestedKnowledgeResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates the items of Conhecimento a segment suggests, under test, so only the simulator uses them until the team
 * fills them in. What the company already has is never touched: an item with the title of an existing one is
 * skipped, and it stops at the limit of items in use. Who may call it is decided by the policy, in the page.
 */
class CreateSuggestedKnowledge
{
    /**
     * @param  int|null  $authorId  who asked, recorded as the creator of each item, as the Conhecimento screen does
     *
     * @throws AiSettingsActionNotAllowed when the catalog does not have the segment; nothing is created
     */
    public function handle(string $segmentId, ?int $authorId = null): SuggestedKnowledgeResult
    {
        $segment = SegmentCatalog::find($segmentId)
            ?? throw new AiSettingsActionNotAllowed('Escolha um segmento da lista.', 'segment');

        return DB::transaction(function () use ($segment, $authorId): SuggestedKnowledgeResult {
            // Two requests at once (a double click, two tabs) take turns: the second sees what the first created,
            // so it neither breaks on the unique title nor goes past the limit of items in use.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::class]);

            $titles = AiKnowledge::query()->pluck('title')->map(fn (string $title): string => Str::lower($title))->all();

            $new = array_values(array_filter(
                $segment->suggestedKnowledge,
                fn (array $item): bool => ! in_array(Str::lower($item['title']), $titles, true),
            ));

            $room = max(0, AiKnowledge::IN_USE_LIMIT - AiKnowledge::inForce(true)->count());
            $fitting = array_slice($new, 0, $room);

            foreach ($fitting as $item) {
                AiKnowledge::query()->create([...$item, 'status' => AiKnowledgeStatus::Testing, 'created_by_user_id' => $authorId]);
            }

            return new SuggestedKnowledgeResult(
                created: count($fitting),
                repeated: count($segment->suggestedKnowledge) - count($new),
                leftOut: count($new) - count($fitting),
            );
        });
    }
}
