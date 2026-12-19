<?php

namespace App\Models;

use Database\Factories\ClosingReasonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Why a conversation was closed. Cadastrável para medir o resultado dos atendimentos.
 *
 * @property int $id
 * @property string $name
 * @property int $position
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Conversation> $conversations
 */
#[Fillable(['name', 'position', 'is_active'])]
class ClosingReason extends Model
{
    /** @use HasFactory<ClosingReasonFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (ClosingReason $reason): void {
            if ($reason->getAttribute('position') === null) {
                $reason->position = static::query()->exists()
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
     * @param  Builder<ClosingReason>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<ClosingReason>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
