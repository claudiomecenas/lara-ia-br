<?php

namespace App\Models\Scopes;

use App\Models\Conversation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Hides conversations created by the Bela simulator from every query.
 * Use `Conversation::withSimulations()` where they are needed.
 *
 * @implements Scope<Conversation>
 */
class NotSimulated implements Scope
{
    /**
     * @param  Builder<covariant Conversation>  $builder
     * @param  Conversation  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('is_simulation'), false);
    }
}
