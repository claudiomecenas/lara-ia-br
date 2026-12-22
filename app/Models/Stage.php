<?php

namespace App\Models;

use App\Models\Scopes\NotSimulated;
use App\Observers\StageObserver;
use App\Support\Ai\AiSettings;
use Database\Factories\StageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $color
 * @property int $position
 * @property bool $is_active
 * @property bool $handled_by_ai
 * @property bool $receives_ai_handoff
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Conversation> $conversations
 * @property-read Collection<int, User> $users people who take care of this stage
 */
#[ObservedBy(StageObserver::class)]
#[Fillable(['name', 'color', 'position', 'is_active', 'handled_by_ai', 'receives_ai_handoff'])]
class Stage extends Model
{
    /** @use HasFactory<StageFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Stage $stage): void {
            if ($stage->getAttribute('position') === null) {
                $stage->position = static::query()->exists()
                    ? (int) static::query()->max('position') + 1
                    : 0;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
            'handled_by_ai' => 'boolean',
            'receives_ai_handoff' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * Whether the stage cannot be deleted: some conversation is open in it, the ones hidden from
     * the operation (simulator) included. Closed conversations do not hold a stage back.
     */
    public function hasOpenConversations(): bool
    {
        return $this->everyConversation()->whereNull('closed_at')->exists();
    }

    /**
     * How many closed conversations stay without a stage when this one is deleted.
     */
    public function closedConversationsCount(): int
    {
        return $this->everyConversation()->whereNotNull('closed_at')->count();
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    private function everyConversation(): HasMany
    {
        return $this->conversations()->withoutGlobalScope(NotSimulated::class);
    }

    /**
     * @param  Builder<Stage>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<Stage>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /**
     * @param  Builder<Stage>  $query
     */
    #[Scope]
    protected function humanHandled(Builder $query): void
    {
        $query->where('handled_by_ai', false);
    }

    /**
     * The first active stage, in board order, where humans take over conversations.
     */
    public static function firstHumanStage(): ?Stage
    {
        return static::query()->active()->humanHandled()->ordered()->first();
    }

    /**
     * Where a conversation goes when it leaves the AI (handoff or take-over): the stage chosen in the
     * configuration of the AI while it is active and human; without one, the active human stage marked
     * with `receives_ai_handoff`, or the first human stage when none is marked.
     */
    public static function aiHandoffStage(): ?Stage
    {
        $chosenId = AiSettings::current()->handoffStageId;
        $chosen = $chosenId === null ? null : static::query()->active()->humanHandled()->whereKey($chosenId)->first();

        return $chosen
            ?? static::query()->active()->humanHandled()->where('receives_ai_handoff', true)->ordered()->first()
            ?? static::firstHumanStage();
    }

    /**
     * The first active stage, in board order, where the AI answers the lead.
     */
    public static function aiStage(): ?Stage
    {
        return static::query()->active()->where('handled_by_ai', true)->ordered()->first();
    }
}
