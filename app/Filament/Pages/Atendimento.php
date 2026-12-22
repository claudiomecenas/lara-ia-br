<?php

namespace App\Filament\Pages;

use App\Actions\Atendimento\MoveConversation;
use App\Actions\Atendimento\PinConversation;
use App\Actions\Atendimento\ReorderStageConversations;
use App\Actions\Atendimento\ReorderStages;
use App\Actions\Atendimento\ReorderTeamColumns;
use App\Actions\Atendimento\ReturnConversation;
use App\Actions\Atendimento\SetBoardSettings;
use App\Actions\Atendimento\SetStageSort;
use App\Actions\Atendimento\TransferConversation;
use App\Actions\Atendimento\UnpinConversation;
use App\Enums\BoardView;
use App\Enums\StageSort;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Filament\Resources\Stages\StageResource;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use App\Support\Ai\AiSettings;
use App\Support\TeamBoardOrder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Computed;

/**
 * @property-read Collection<int, Stage> $stages
 * @property-read array<int|string, string> $personOptions
 * @property-read array<int, StageSort> $stageSorts
 * @property-read BoardView $boardView
 * @property-read StageSort $teamSort
 * @property-read SupportCollection<int, array{key: string, name: string, kind: string, conversations: Collection<int, Conversation>}> $teamColumns
 */
class Atendimento extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $navigationLabel = 'Atendimento';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Atendimento';

    protected static ?string $slug = 'atendimento';

    protected string $view = 'filament.pages.atendimento';

    /** Column key of the team view for the conversations without attendant. */
    public const string UNASSIGNED = TeamBoardOrder::UNASSIGNED;

    /** Column key of the team view for the conversations in a stage handled by the AI. */
    public const string AI = TeamBoardOrder::AI;

    /**
     * The person filter of the view by stages: "all", "mine", "unassigned" or a user id. Not kept: a new visit
     * opens on everyone, so nobody finds the board empty the day after. Any other value behaves as "all".
     */
    public string $person = 'all';

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('createStage')
                ->label('Nova etapa')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Nova etapa')
                ->modalSubmitActionLabel('Criar')
                ->schema([
                    TextInput::make('name')
                        ->label('Nome')
                        ->required()
                        ->maxLength(100),
                    ColorPicker::make('color')
                        ->label('Cor')
                        ->required()
                        ->rules(['regex:/^#[0-9A-Fa-f]{6}$/']),
                ])
                ->action(function (array $data): void {
                    Stage::query()->create([
                        'name' => $data['name'],
                        'color' => $data['color'],
                        'is_active' => true,
                    ]);

                    $this->forgetBoard();

                    Notification::make()
                        ->success()
                        ->title('Etapa criada')
                        ->send();
                }),
            Action::make('manageStages')
                ->label('Gerenciar etapas')
                ->icon(Heroicon::OutlinedCog6Tooth)
                ->color('gray')
                ->url(StageResource::getUrl()),
        ];
    }

    /**
     * @return Collection<int, Stage>
     */
    #[Computed]
    public function stages(): Collection
    {
        $stages = Stage::query()
            ->active()
            ->ordered()
            ->with(['conversations' => fn (HasMany $query) => $query->open()->ordered()->with(['contact', 'assignee', 'stage', 'pinnedBy'])->withCount('contactConversations')->withLastDelivery()])
            ->get();

        $user = $this->currentUser();

        foreach ($stages as $stage) {
            $stage->setRelation('conversations', self::sortConversations($stage->conversations, $user->stageSort($stage)));

            if ($this->personFilter() !== 'all') {
                $stage->setRelation('conversations', $stage->conversations->filter($this->shownByFilter(...))->values());
            }
        }

        return $stages;
    }

    /**
     * The choices of the person filter: everyone, mine, unassigned, then each person with an open conversation
     * (alphabetical), keyed by id (PHP turns those keys into integers).
     *
     * @return array<int|string, string>
     */
    #[Computed]
    public function personOptions(): array
    {
        $people = User::query()
            ->whereIn('id', Conversation::query()->open()->whereHas('stage', fn ($query) => $query->active())->whereNotNull('assigned_user_id')->select('assigned_user_id'))
            ->get()
            ->sortBy([fn (User $a, User $b): int => [mb_strtolower($a->name), $a->id] <=> [mb_strtolower($b->name), $b->id]]);

        $options = ['all' => 'Todos', 'mine' => 'Meus', 'unassigned' => 'Sem responsável'];

        foreach ($people as $person) {
            $options[(string) $person->id] = $person->name;
        }

        return $options;
    }

    public function updatedPerson(): void
    {
        $this->forgetBoard();
    }

    /**
     * A person who left the filter's choices (no open conversation any more) gives way to "Todos", so the
     * select says what the board shows.
     */
    public function rendering(): void
    {
        if (! array_key_exists($this->person, $this->personOptions)) {
            $this->person = 'all';
        }
    }

    private function personFilter(): string
    {
        return array_key_exists($this->person, $this->personOptions) ? $this->person : 'all';
    }

    private function shownByFilter(Conversation $conversation): bool
    {
        return match ($filter = $this->personFilter()) {
            'all' => true,
            'mine' => $conversation->assigned_user_id === $this->currentUser()->id,
            'unassigned' => $conversation->assigned_user_id === null,
            default => $conversation->assigned_user_id === (int) $filter,
        };
    }

    /**
     * The whole order of a column after a drag with the person filter on: the visible cards take the new order
     * among themselves and the hidden ones keep their place. The cards whose order changed are the dragged
     * ones (the visible cards outside the longest common order; on a tie, the lower card is the one that moved
     * up); each of them goes right before the next visible card that did not move, or to the end. The hidden
     * cards stay right after the same card that did not move they followed (at the start if none did). Ids
     * absent from the new visible order are the hidden ones; a new id is placed where it was dropped. When the
     * dragged card is given, it is exactly the one that moved (never an anchor of the hidden cards): no guessing.
     *
     * @param  list<int>  $fullOrder
     * @param  list<int>  $visibleNewOrder
     * @return list<int>
     */
    public static function mergeHidden(array $fullOrder, array $visibleNewOrder, ?int $dragged = null): array
    {
        $visibleNew = array_values(array_unique($visibleNewOrder));
        $visibleOld = array_values(array_filter($fullOrder, fn (int $id): bool => in_array($id, $visibleNew, true)));
        if ($visibleOld === $visibleNew) {
            return $fullOrder;
        }

        $kept = $dragged !== null && in_array($dragged, $visibleOld, true)
            ? array_fill_keys(array_values(array_diff($visibleOld, [$dragged])), true)
            : self::longestCommonOrder($visibleOld, $visibleNew);

        $merged = array_values(array_filter($fullOrder, fn (int $id): bool => ! in_array($id, $visibleNew, true) || isset($kept[$id])));
        $moved = [];

        foreach ($visibleNew as $id) {
            if (! isset($kept[$id])) {
                $moved[] = $id;

                continue;
            }

            if ($moved !== []) {
                array_splice($merged, (int) array_search($id, $merged, true), 0, $moved);
                $moved = [];
            }
        }

        return [...$merged, ...$moved];
    }

    /**
     * The ids kept in place: a longest common subsequence of the two orders, preferring the earlier cards of the old one.
     *
     * @param  list<int>  $old
     * @param  list<int>  $new
     * @return array<int, true>
     */
    private static function longestCommonOrder(array $old, array $new): array
    {
        $rows = count($old);
        $columns = count($new);
        $lengths = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));

        for ($i = $rows - 1; $i >= 0; $i--) {
            for ($j = $columns - 1; $j >= 0; $j--) {
                $lengths[$i][$j] = $old[$i] === $new[$j]
                    ? $lengths[$i + 1][$j + 1] + 1
                    : max($lengths[$i + 1][$j], $lengths[$i][$j + 1]);
            }
        }

        $kept = [];
        $i = 0;
        $j = 0;

        while ($i < $rows && $j < $columns) {
            if ($old[$i] === $new[$j]) {
                $kept[$old[$i]] = true;
                $i++;
                $j++;
            } elseif ($lengths[$i][$j + 1] >= $lengths[$i + 1][$j]) {
                $j++;
            } else {
                $i++;
            }
        }

        return $kept;
    }

    /**
     * The order the user picked for each active stage, for the picker on top of each column.
     *
     * @return array<int, StageSort>
     */
    #[Computed]
    public function stageSorts(): array
    {
        $user = $this->currentUser();

        return $this->stages->mapWithKeys(fn (Stage $stage): array => [$stage->id => $user->stageSort($stage)])->all();
    }

    /**
     * The cards of a stage in the order picked. "Espera por resposta": who waits for the team, the
     * longest wait first, then the others by latest message. "Mais recentes": latest message first.
     * "Manual": the shared dragged order, as loaded.
     *
     * @param  Collection<int, Conversation>  $conversations
     * @return Collection<int, Conversation>
     */
    public static function sortConversations(Collection $conversations, StageSort $sort): Collection
    {
        $latestFirst = fn (Conversation $a, Conversation $b): int => [$b->lastActivityAt()->getTimestamp(), $a->id] <=> [$a->lastActivityAt()->getTimestamp(), $b->id];

        $sorted = match ($sort) {
            StageSort::Manual => $conversations,
            StageSort::Recent => $conversations->sort($latestFirst)->values(),
            StageSort::Awaiting => $conversations->sort(function (Conversation $a, Conversation $b) use ($latestFirst): int {
                $aWaits = $a->awaiting_reply_since;
                $bWaits = $b->awaiting_reply_since;

                if ($aWaits !== null && $bWaits !== null) {
                    return [$aWaits->getTimestamp(), $a->id] <=> [$bWaits->getTimestamp(), $b->id];
                }

                if ($aWaits !== null || $bWaits !== null) {
                    return $aWaits !== null ? -1 : 1;
                }

                return $latestFirst($a, $b);
            })->values(),
        };

        // Pinned cards go on top for the whole team, whatever the order; inside each group the order holds.
        return $sorted->filter(fn (Conversation $conversation): bool => $conversation->isPinned())
            ->concat($sorted->reject(fn (Conversation $conversation): bool => $conversation->isPinned()))
            ->values();
    }

    public function setStageSort(int|string $stageId, string $sort): void
    {
        $stage = Stage::query()->active()->findOrFail((int) $stageId);
        $picked = StageSort::tryFrom($sort);

        if ($picked === null) {
            return;
        }

        app(SetStageSort::class)->handle($this->currentUser(), $stage, $picked);

        $this->forgetBoard();
    }

    /**
     * Called by the page's Alpine on real-time events, held back while a card or column is being dragged.
     */
    public function refreshBoard(): void
    {
        $this->forgetBoard();
    }

    public function moveConversation(int|string $conversationId, int|string $position, int|string $stageId): void
    {
        $conversation = Conversation::query()->with('contact')->findOrFail((int) $conversationId);
        $stage = Stage::query()->active()->findOrFail((int) $stageId);
        $user = $this->currentUser();
        $sort = $user->stageSort($stage);

        $filtered = $this->personFilter() !== 'all';

        if ($conversation->stage_id !== $stage->id) {
            // Dropped on a sorted column, the index is the one of the order shown: the manual order gets it on top.
            // With the person filter on, the index counts the visible cards: it lands before the one it was dropped on.
            // Pinned cards on top make the order shown differ from the manual one, like the filter does.
            $index = match (true) {
                $sort !== StageSort::Manual => 0,
                $filtered || $this->hasPinned($stage) => $this->fullIndex($stage, (int) $position, $conversation),
                default => (int) $position,
            };

            $this->move($conversation, $stage, $index, announce: true);

            return;
        }

        if (! $conversation->isOpen() || ($sort === StageSort::Manual && ! $filtered && ! $this->hasPinned($stage))) {
            $this->move($conversation, $stage, (int) $position, announce: false);

            return;
        }

        // Dragged inside a sorted column: what the user saw, with the card where it was dropped,
        // becomes the manual order, and the column turns manual for this user only. With the person
        // filter on, the cards out of sight keep their place around the visible ones.
        $all = self::sortConversations(Conversation::query()->open()->where('stage_id', $stage->id)->ordered()->get(), $sort);
        $seen = ($filtered ? $all->filter($this->shownByFilter(...)) : $all)
            ->pluck('id')->reject(fn (int $id): bool => $id === $conversation->id)->values()->all();
        array_splice($seen, max(0, min((int) $position, count($seen))), 0, [$conversation->id]);

        if ($filtered) {
            $seen = self::mergeHidden(array_values($all->map(fn (Conversation $card): int => $card->id)->all()), $seen, $conversation->id);
        }

        app(ReorderStageConversations::class)->handle($stage, $seen);

        if ($sort === StageSort::Manual) {
            $this->forgetBoard();

            return;
        }

        app(SetStageSort::class)->handle($user, $stage, StageSort::Manual);

        $this->forgetBoard();
    }

    /**
     * The position in the whole manual order of a stage of a drop at an index of the column as shown
     * (pinned cards on top, person filter applied): right before the card shown at that index, or at the end.
     * A common card dropped on the pinned ones goes right below them: before the first common card shown.
     */
    private function fullIndex(Stage $stage, int $visibleIndex, Conversation $moved): int
    {
        $all = Conversation::query()->open()->where('stage_id', $stage->id)->ordered()->get();
        $sorted = self::sortConversations($all, StageSort::Manual);
        $shown = ($this->personFilter() !== 'all' ? $sorted->filter($this->shownByFilter(...)) : $sorted)->values();
        $target = $shown->get(max(0, $visibleIndex));

        if ($target !== null && $target->isPinned() && ! $moved->isPinned()) {
            $target = $shown->first(fn (Conversation $conversation): bool => ! $conversation->isPinned());
        }

        return $target === null ? $all->count() : (int) $all->search(fn (Conversation $conversation): bool => $conversation->id === $target->id);
    }

    private function hasPinned(Stage $stage): bool
    {
        return Conversation::query()->open()->where('stage_id', $stage->id)->whereNotNull('pinned_at')->exists();
    }

    /**
     * The card menu ("Mover para…"): the touch-friendly way to change stage, landing at the top of the target.
     */
    public function moveConversationToStage(int|string $conversationId, int|string $stageId): void
    {
        $conversation = Conversation::query()->with('contact')->findOrFail((int) $conversationId);
        $stage = Stage::query()->active()->findOrFail((int) $stageId);

        $this->move($conversation, $stage, 0, announce: $conversation->isOpen() && $conversation->stage_id !== $stage->id);
    }

    private function move(Conversation $conversation, Stage $stage, int $position, bool $announce): void
    {
        try {
            app(MoveConversation::class)->handle($conversation, $stage, $position);
        } catch (ConversationActionNotAllowed $exception) {
            $this->refuse($exception->getMessage());

            return;
        }

        $this->forgetBoard();

        if ($announce) {
            Notification::make()
                ->success()
                ->title("{$conversation->contact->name} movida para {$stage->name}")
                ->send();
        }
    }

    public function reorderStages(int|string $stageId, int|string $position): void
    {
        $stage = Stage::query()->active()->findOrFail((int) $stageId);

        app(ReorderStages::class)->handle($stage, (int) $position);

        $this->forgetBoard();
    }

    /**
     * The view of the board the user has open: "Por etapas" or "Por time".
     */
    #[Computed]
    public function boardView(): BoardView
    {
        return $this->currentUser()->boardView();
    }

    /**
     * The order of every column of the team view, one choice for the whole view.
     */
    #[Computed]
    public function teamSort(): StageSort
    {
        return $this->currentUser()->teamSort();
    }

    /**
     * The columns of the team view, in the order of the team (`TeamBoardOrder`, picked by dragging; while nobody
     * dragged: "Sem responsável", the AI's, then the people by name): "Sem responsável", one per person who has an
     * open conversation or takes care of a stage, and the AI's, only when it has something. A conversation in
     * a stage handled by the AI sits in the AI's column whoever its attendant is. The key is "unassigned", the
     * person's id or "ai"; the kind is "unassigned", "user" or "ai" (Collection generics cannot keep the literals).
     *
     * @return SupportCollection<int, array{key: string, name: string, kind: string, conversations: Collection<int, Conversation>}>
     */
    #[Computed]
    public function teamColumns(): SupportCollection
    {
        $conversations = Conversation::query()
            ->open()
            ->whereHas('stage', fn ($query) => $query->active())
            ->ordered()
            ->with(['contact', 'assignee', 'stage', 'pinnedBy'])
            ->withCount('contactConversations')
            ->withLastDelivery()
            ->get();
        $sort = $this->teamSort;

        $withAi = $conversations->filter(fn (Conversation $conversation): bool => $conversation->stage->handled_by_ai);
        $withTeam = $conversations->reject(fn (Conversation $conversation): bool => $conversation->stage->handled_by_ai);

        $people = User::query()
            ->where(fn ($query) => $query->whereHas('stages')->orWhereKey($withTeam->pluck('assigned_user_id')->filter()->unique()->all()))
            ->get();

        $drawn = [self::UNASSIGNED => self::teamColumn(self::UNASSIGNED, 'Sem responsável', 'unassigned', $withTeam->filter(fn (Conversation $conversation): bool => $conversation->assigned_user_id === null), $sort)];

        foreach ($people as $person) {
            $drawn[(string) $person->id] = self::teamColumn((string) $person->id, $person->name, 'user', $withTeam->filter(fn (Conversation $conversation): bool => $conversation->assigned_user_id === $person->id), $sort);
        }

        if ($withAi->isNotEmpty()) {
            $drawn[self::AI] = self::teamColumn(self::AI, AiSettings::name(), 'ai', $withAi, $sort);
        }

        // One order for everybody, picked by dragging the columns.
        $columns = new SupportCollection;

        foreach (TeamBoardOrder::keys() as $key) {
            if (isset($drawn[$key])) {
                $columns->push($drawn[$key]);
            }
        }

        return $columns;
    }

    /**
     * @param  'unassigned'|'user'|'ai'  $kind
     * @param  Collection<int, Conversation>  $conversations
     * @return array{key: string, name: string, kind: string, conversations: Collection<int, Conversation>}
     */
    private static function teamColumn(string $key, string $name, string $kind, Collection $conversations, StageSort $sort): array
    {
        return ['key' => $key, 'name' => $name, 'kind' => $kind, 'conversations' => self::sortConversations($conversations, $sort)];
    }

    /**
     * A column of the team view dropped at an index, among the columns drawn. Every column moves, the
     * unassigned one and the AI's too.
     */
    public function reorderTeamColumns(int|string $columnKey, int|string $position): void
    {
        $keys = $this->teamColumns->pluck('key');

        if ($keys->contains((string) $columnKey)) {
            $others = $keys->reject(fn (string $key): bool => $key === (string) $columnKey)->values();

            app(ReorderTeamColumns::class)->handle((string) $columnKey, $others->get(max(0, (int) $position)));
        }

        $this->forgetBoard();
    }

    public function setBoardView(string $view): void
    {
        $picked = BoardView::tryFrom($view);

        if ($picked === null) {
            return;
        }

        app(SetBoardSettings::class)->handle($this->currentUser(), view: $picked);

        $this->forgetBoard();
    }

    public function setTeamSort(string $sort): void
    {
        $picked = StageSort::tryFrom($sort);

        if ($picked === null || $picked === StageSort::Manual) {
            return;
        }

        app(SetBoardSettings::class)->handle($this->currentUser(), teamSort: $picked);

        $this->forgetBoard();
    }

    /**
     * A card dropped on a column of the team view (the position is ignored: the columns are sorted).
     */
    public function transferByDrag(int|string $conversationId, int|string $position, int|string $columnKey): void
    {
        $this->transferToColumn($conversationId, (string) $columnKey);
    }

    /**
     * Give the conversation to the person of the column, or back to Pendentes on "Sem responsável".
     * Used by the drag in the team view and by the card menu ("Transferir para…") on phones.
     */
    public function transferToColumn(int|string $conversationId, string $columnKey): void
    {
        if ($columnKey !== self::UNASSIGNED && $columnKey !== self::AI && ! ctype_digit($columnKey)) {
            return;
        }

        $conversation = Conversation::query()->with(['contact', 'stage'])->findOrFail((int) $conversationId);

        if ($columnKey === self::AI || $conversation->stage->handled_by_ai) {
            $this->refuse('Conversas com a IA não são transferidas por aqui');

            return;
        }

        $current = $conversation->assigned_user_id === null ? self::UNASSIGNED : (string) $conversation->assigned_user_id;

        if ($columnKey === $current) {
            return;
        }

        $actor = $this->currentUser();

        try {
            if ($columnKey === self::UNASSIGNED) {
                app(ReturnConversation::class)->handle($conversation, $actor);
                $title = 'Conversa devolvida para Pendentes';
            } else {
                $target = User::query()->find((int) $columnKey);

                if ($target === null) {
                    $this->refuse('Atendente não encontrado');

                    return;
                }

                app(TransferConversation::class)->handle($conversation, $actor, $target);
                $title = 'Conversa transferida';
            }
        } catch (ConversationActionNotAllowed $exception) {
            $this->refuse($exception->getMessage());

            return;
        }

        $this->forgetBoard();

        Notification::make()->success()->title($title)->send();
    }

    /**
     * The pin icon of a card: pins it for the whole team, or takes the pin off (only who pinned may).
     * The icon says what it does, so a stale board never turns a "Fixar" into an unpin.
     */
    public function togglePin(int|string $conversationId, bool $pin): void
    {
        $conversation = Conversation::query()->findOrFail((int) $conversationId);
        $user = $this->currentUser();

        try {
            $pin
                ? app(PinConversation::class)->handle($conversation, $user)
                : app(UnpinConversation::class)->handle($conversation, $user);
        } catch (ConversationActionNotAllowed $exception) {
            $this->refuse($exception->getMessage());

            return;
        }

        $this->forgetBoard();
    }

    /**
     * A tap on the pin someone else put: on a phone there is no tooltip to tell who.
     */
    public function showPinOwner(int|string $conversationId): void
    {
        $conversation = Conversation::query()->with('pinnedBy')->findOrFail((int) $conversationId);

        if (! $conversation->isPinned()) {
            $this->forgetBoard();

            return;
        }

        Notification::make()
            ->info()
            ->title($conversation->pinnedBy === null ? 'Fixada' : "Fixada por {$conversation->pinnedBy->name}")
            ->body('Só quem fixou pode desafixar.')
            ->send();
    }

    private function refuse(string $message): void
    {
        $this->forgetBoard();

        Notification::make()->danger()->title($message)->send();
    }

    private function forgetBoard(): void
    {
        unset($this->stages, $this->personOptions, $this->stageSorts, $this->boardView, $this->teamSort, $this->teamColumns);
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
