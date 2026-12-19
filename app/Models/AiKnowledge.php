<?php

namespace App\Models;

use App\Enums\AiKnowledgeStatus;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Database\Factories\AiKnowledgeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something the team taught the AI ("Conhecimento da Bela"): facts about a campaign, an event or a
 * season, sent to the AI with every conversation while in force, so it does not ask the lead what
 * the company advertised.
 *
 * @property int $id
 * @property string $title
 * @property string|null $keywords how clients call the subject, free text separated by commas
 * @property string $content what the AI should know
 * @property AiKnowledgeStatus $status
 * @property CarbonImmutable|null $expires_on last local (São Paulo) day it is in force, inclusive
 * @property int|null $created_by_user_id informative only
 * @property int|null $updated_by_user_id who edited it last; informative only
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 * @property-read User|null $editor
 */
#[Fillable(['title', 'keywords', 'content', 'status', 'expires_on', 'created_by_user_id', 'updated_by_user_id'])]
class AiKnowledge extends Model
{
    /** @use HasFactory<AiKnowledgeFactory> */
    use HasFactory;

    /** How many records may be in use (active or under test, not expired) at the same time. */
    public const int IN_USE_LIMIT = 30;

    protected $table = 'ai_knowledge';

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => AiKnowledgeStatus::Testing->value,
        'keywords' => null,
        'expires_on' => null,
        'created_by_user_id' => null,
        'updated_by_user_id' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AiKnowledgeStatus::class,
            'expires_on' => 'immutable_date:Y-m-d',
        ];
    }

    /**
     * @return Attribute<string, string>
     */
    protected function title(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => trim($value));
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function keywords(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => trim((string) $value) === '' ? null : trim((string) $value));
    }

    /**
     * @return Attribute<string, string>
     */
    protected function content(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => trim($value));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /**
     * The only definition of "in force": not expired and active; the simulator also gets what is under test.
     *
     * @param  Builder<AiKnowledge>  $query
     */
    #[Scope]
    protected function inForce(Builder $query, bool $forSimulation = false): void
    {
        $query
            ->whereIn('status', self::statusesInForce($forSimulation))
            ->where(fn (Builder $query) => $query->whereNull('expires_on')->orWhere('expires_on', '>=', self::today()));
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->toDateString() < self::today();
    }

    public function isInForce(bool $forSimulation = false): bool
    {
        return ! $this->isExpired() && in_array($this->status, self::statusesInForce($forSimulation), true);
    }

    /**
     * @return list<AiKnowledgeStatus>
     */
    private static function statusesInForce(bool $forSimulation): array
    {
        return $forSimulation ? [AiKnowledgeStatus::Active, AiKnowledgeStatus::Testing] : [AiKnowledgeStatus::Active];
    }

    /** The current calendar day where the team is (São Paulo), the one `expires_on` is written in. */
    private static function today(): string
    {
        return LocalTime::now()->toDateString();
    }
}
