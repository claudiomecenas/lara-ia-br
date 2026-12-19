<?php

namespace App\Support;

use App\Enums\NotifyScope;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * How many conversations want this user's attention: the number in the browser tab title.
 * Open, outside the AI stage, with unread lead messages or freshly handed over by the AI,
 * within the user's alert scope. Each conversation counts once.
 */
class AttentionCounter
{
    public static function count(User $user): int
    {
        return Conversation::query()
            ->open()
            ->whereHas('stage', fn (Builder $stage) => $stage->where('handled_by_ai', false))
            ->where(fn (Builder $query) => $query->where('unread_count', '>', 0)->orWhereNotNull('handed_off_at'))
            ->when($user->notify_scope === NotifyScope::Mine, fn (Builder $query) => $query->where(
                fn (Builder $mine) => $mine->where('assigned_user_id', $user->id)->orWhere(
                    fn (Builder $pending) => $pending->whereNull('assigned_user_id')->when(
                        $user->stageIds() !== [],
                        fn (Builder $stages) => $stages->where(
                            fn (Builder $own) => $own->whereIn('stage_id', $user->stageIds())->orWhereDoesntHave('stage.users'),
                        ),
                    ),
                ),
            ))
            ->count();
    }
}
