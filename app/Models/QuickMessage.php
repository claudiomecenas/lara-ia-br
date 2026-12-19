<?php

namespace App\Models;

use App\Observers\QuickMessageObserver;
use Carbon\CarbonImmutable;
use Database\Factories\QuickMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A quick message ("mensagem rápida"): a ready text with a title, registered by the team and used
 * in the Chat, sent at once or dropped into the message field. One register for the whole team.
 *
 * @property int $id
 * @property string $title
 * @property string|null $body
 * @property list<string>|null $images ordered paths on the media disk, under IMAGE_DIRECTORY
 * @property bool $is_active inactive ones stay in the register and leave the Chat list
 * @property int|null $created_by_user_id who registered it; informative only
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 */
#[Fillable(['title', 'body', 'images', 'is_active', 'created_by_user_id'])]
#[ObservedBy(QuickMessageObserver::class)]
class QuickMessage extends Model
{
    public const IMAGE_DIRECTORY = 'quick-messages';

    public const MAX_IMAGES = 5;

    /** @use HasFactory<QuickMessageFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'images' => 'array',
        ];
    }

    /**
     * Whether a path is a quick message image: inside IMAGE_DIRECTORY, without climbing out.
     * The list comes from a form, so anything else is never served nor deleted.
     */
    public static function isImagePath(string $path): bool
    {
        return str_starts_with($path, self::IMAGE_DIRECTORY.'/')
            && ! in_array('..', explode('/', str_replace('\\', '/', $path)), strict: true);
    }

    public function hasImages(): bool
    {
        return $this->images !== null && $this->images !== [];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @param  Builder<QuickMessage>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
