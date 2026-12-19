<?php

namespace App\Models;

use App\Enums\SimulationMode;
use App\Enums\SimulationOutcome;
use App\Enums\SimulationVerdict;
use App\Models\Scopes\NotSimulated;
use Carbon\CarbonImmutable;
use Database\Factories\SimulationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $conversation_id
 * @property int $user_id
 * @property SimulationMode $mode
 * @property string|null $phone
 * @property string|null $client_name
 * @property SimulationOutcome|null $outcome
 * @property string|null $closing_reason
 * @property int $ai_messages
 * @property SimulationVerdict|null $verdict
 * @property string|null $comment
 * @property CarbonImmutable|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Conversation $conversation
 * @property-read User $user
 */
#[Fillable([
    'conversation_id',
    'user_id',
    'mode',
    'phone',
    'client_name',
    'outcome',
    'closing_reason',
    'ai_messages',
    'verdict',
    'comment',
    'finished_at',
])]
class Simulation extends Model
{
    /** @use HasFactory<SimulationFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'ai_messages' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => SimulationMode::class,
            'outcome' => SimulationOutcome::class,
            'verdict' => SimulationVerdict::class,
            'ai_messages' => 'integer',
            'finished_at' => 'immutable_datetime',
        ];
    }

    /**
     * The simulated conversation, which the global scope would otherwise hide.
     *
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class)->withoutGlobalScope(NotSimulated::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpen(): bool
    {
        return $this->outcome === null;
    }

    public function isEvaluated(): bool
    {
        return $this->verdict !== null;
    }
}
