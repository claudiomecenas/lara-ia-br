<?php

namespace App\Models;

use App\Models\Scopes\NotSimulated;
use Carbon\CarbonImmutable;
use Database\Factories\AiAccessKeyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The short-lived key one call to the n8n carries, tied to its conversation. Only the hash is stored; keys are
 * issued and resolved by `App\Support\Ai\AiAccessKeys`.
 *
 * @property int $id
 * @property int $conversation_id
 * @property string $key_hash SHA-256 of the key
 * @property CarbonImmutable $expires_at
 * @property int|null $recorded_message_id the reply of the AI recorded with this key
 * @property CarbonImmutable|null $created_at
 * @property-read Conversation $conversation
 */
#[Fillable(['conversation_id', 'key_hash', 'expires_at', 'recorded_message_id'])]
#[Hidden(['key_hash'])]
class AiAccessKey extends Model
{
    /** @use HasFactory<AiAccessKeyFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * The conversation of the call, simulated ones included (the global scope would hide them).
     *
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class)->withoutGlobalScope(NotSimulated::class);
    }
}
