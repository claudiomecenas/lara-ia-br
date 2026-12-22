<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\BoardView;
use App\Enums\NotifyScope;
use App\Enums\StageSort;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property NotifyScope $notify_scope
 * @property bool $sound_enabled
 * @property bool $browser_notifications_enabled
 * @property array<int, string>|null $stage_sorts order of the cards picked for each stage of the board, by stage id
 * @property array{view?: string, team_sort?: string}|null $board_settings the board view and the order of the team view
 * @property int|null $board_position place of the person's column in the team view, one order for everybody (see `TeamBoardOrder`); null until someone orders
 * @property list<string>|null $recent_emojis the last emojis picked in the emoji panel of the Chat, newest first (written by `RecordEmojiUse`)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Stage> $stages
 */
#[Fillable(['name', 'email', 'password', 'notify_scope', 'sound_enabled', 'browser_notifications_enabled', 'stage_sorts', 'board_settings', 'recent_emojis'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Alert defaults for every new user, whatever creates it (factory, Users form, initial content).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'notify_scope' => 'mine',
        'sound_enabled' => true,
        'browser_notifications_enabled' => true,
        'stage_sorts' => null,
        'board_settings' => null,
        'board_position' => null,
        'recent_emojis' => null,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'notify_scope' => NotifyScope::class,
            'sound_enabled' => 'boolean',
            'browser_notifications_enabled' => 'boolean',
            'stage_sorts' => 'array',
            'board_settings' => 'array',
            'recent_emojis' => 'array',
        ];
    }

    /**
     * A person of a company enters only the panel of the company, never the one of the platform.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin';
    }

    /**
     * The highest level among the user's roles; zero without a role.
     */
    public function maxLevel(): int
    {
        return (int) ($this->roles()->max('level') ?? 0);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(UserRole::SuperAdmin->value);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * @return BelongsToMany<Stage, $this>
     */
    public function stages(): BelongsToMany
    {
        return $this->belongsToMany(Stage::class);
    }

    /**
     * Ids of the stages this user takes care of (one query, memoized on the instance).
     *
     * @return list<int>
     */
    public function stageIds(): array
    {
        return once(fn (): array => array_values($this->stages()->pluck('stages.id')->map(fn (mixed $id): int => (int) $id)->all()));
    }

    /**
     * How this user orders the cards of a stage of the board; "Espera por resposta" unless picked otherwise.
     */
    public function stageSort(Stage|int $stage): StageSort
    {
        $id = $stage instanceof Stage ? $stage->id : $stage;

        return StageSort::tryFrom($this->stage_sorts[$id] ?? '') ?? StageSort::Awaiting;
    }

    /**
     * Which view of the board this user has open; "Por etapas" unless picked otherwise.
     */
    public function boardView(): BoardView
    {
        return ($this->board_settings['view'] ?? null) === BoardView::Team->value ? BoardView::Team : BoardView::Stages;
    }

    /**
     * How this user orders the cards of the team view: "Mais recentes" or, by default, "Espera por resposta".
     */
    public function teamSort(): StageSort
    {
        return ($this->board_settings['team_sort'] ?? null) === StageSort::Recent->value ? StageSort::Recent : StageSort::Awaiting;
    }
}
