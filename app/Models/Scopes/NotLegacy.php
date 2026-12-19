<?php

namespace App\Models\Scopes;

use App\Models\Conversation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Hides the conversations imported from the JetSales from every query: they are an archive,
 * never part of the operation. Use `Conversation::withLegacy()` or `legacyOnly()` where they are needed.
 *
 * @implements Scope<Conversation>
 */
class NotLegacy implements Scope
{
    /**
     * @param  Builder<covariant Conversation>  $builder
     * @param  Conversation  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('is_legacy'), false);
    }
}
