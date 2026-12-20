<?php

namespace App\Livewire\Chat;

use App\Actions\Atendimento\PinConversation;
use App\Actions\Atendimento\StartConversationWithContact;
use App\Actions\Atendimento\UnpinConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Filament\Resources\Contacts\Schemas\ContactForm;
use App\Livewire\Concerns\ListensOnTenantChannel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\User;
use App\Support\AiClosureCounter;
use App\Support\PendingCounter;
use App\Support\PhoneNormalizer;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * @property-read Collection<int, Conversation> $conversations
 * @property-read array{ativos: int, pendentes: int, todas: int} $counts
 */
class ConversationList extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use ListensOnTenantChannel;

    /** @var list<string> */
    public const array TABS = ['ativos', 'pendentes', 'todas', 'fechados'];

    public const int CLOSED_LIMIT = 50;

    public const string CLOSED_BY_AI = 'ia';

    #[Reactive]
    public ?int $selectedConversationId = null;

    #[Url(as: 'aba')]
    public string $tab = 'ativos';

    #[Url(as: 'fechadas')]
    public string $closedFilter = '';

    public string $search = '';

    public function mount(): void
    {
        $this->tab = $this->normalizeTab($this->tab);
        $this->closedFilter = $this->tab === 'fechados' && $this->closedFilter === self::CLOSED_BY_AI ? self::CLOSED_BY_AI : '';
    }

    public function setTab(string $tab): void
    {
        $this->tab = $this->normalizeTab($tab);

        if ($this->tab !== 'fechados') {
            $this->closedFilter = '';
        }

        unset($this->conversations);
    }

    public function toggleClosedFilter(): void
    {
        $this->closedFilter = $this->closedFilter === self::CLOSED_BY_AI ? '' : self::CLOSED_BY_AI;
        unset($this->conversations);
    }

    /**
     * "Nova conversa": pick a contact, or register a new one with the "+" of the field, and talk
     * to it. Goes to the conversation the contact already has open, or opens one for who is asking.
     */
    public function startConversationAction(): Action
    {
        return Action::make('startConversation')
            ->label('Nova conversa')
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading('Nova conversa')
            ->modalDescription('Escolha o contato ou cadastre um novo pelo +. Se ele já tiver uma conversa aberta, ela é aberta; senão, começa uma nova com você.')
            ->modalSubmitActionLabel('Abrir conversa')
            ->schema([
                Select::make('contact_id')
                    ->label('Contato')
                    ->placeholder('Digite o nome ou o telefone')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => $this->contactOptions($search))
                    ->getOptionLabelUsing(fn (mixed $value): ?string => $this->contactLabel(Contact::query()->real()->whereKey(is_numeric($value) ? (int) $value : 0)->first()))
                    ->createOptionForm(ContactForm::entryFields())
                    ->createOptionUsing(fn (array $data): int => $this->registerContact($data))
                    ->createOptionAction(fn (Action $action): Action => $action
                        ->tooltip('Cadastrar novo contato')
                        ->modalHeading('Novo contato')
                        ->modalSubmitActionLabel('Cadastrar')
                        ->visible(fn (): bool => $this->currentUser()->can('create', Contact::class)))
                    ->required(),
            ])
            ->action(function (array $data): void {
                $contact = Contact::query()->real()->whereKey((int) ($data['contact_id'] ?? 0))->first();

                if ($contact === null) {
                    Notification::make()->danger()->title('Contato não encontrado')->send();

                    return;
                }

                try {
                    $conversation = app(StartConversationWithContact::class)->handle($contact, $this->currentUser());
                } catch (ConversationActionNotAllowed $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                $this->search = '';
                $this->setTab($conversation->assigned_user_id === $this->currentUser()->id ? 'ativos' : 'todas');
                unset($this->counts);
                $this->select($conversation->id);
            });
    }

    /**
     * The contact registered inside the "Nova conversa" dialog, by who may create contacts. The
     * model does the rest: canonical phone, "Manual" as the source.
     *
     * @param  array<string, mixed>  $data
     */
    private function registerContact(array $data): int
    {
        Gate::forUser($this->currentUser())->authorize('create', Contact::class);

        // The created hook writes the email list in the same transaction as the contact.
        return DB::transaction(fn (): int => Contact::query()->create([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
        ])->id);
    }

    /**
     * Contacts to start a conversation with, by name (accents and case ignored) or phone digits.
     * The trash and the simulator contacts are out.
     *
     * @return array<int, string> contact id => "Nome · telefone"
     */
    public function contactOptions(string $search): array
    {
        $search = trim($search);

        if (mb_strlen($search) < 2) {
            return [];
        }

        $digits = PhoneNormalizer::digits($search);
        $escaped = addcslashes($search, '%_\\');
        $options = [];

        $contacts = Contact::query()
            ->real()
            ->where(function (Builder $where) use ($escaped, $digits): void {
                $where->whereRaw('unaccent(lower(name)) like unaccent(lower(?))', ["%{$escaped}%"]);

                if (strlen($digits) >= 4) {
                    $where->orWhere('phone', 'like', "%{$digits}%")
                        ->orWhereHas('phones', fn (Builder $phones): Builder => $phones->where('phone', 'like', "%{$digits}%"));
                }
            })
            ->orderBy('name')
            ->limit(20)
            ->get();

        foreach ($contacts as $contact) {
            $options[$contact->id] = (string) $this->contactLabel($contact);
        }

        return $options;
    }

    private function contactLabel(?Contact $contact): ?string
    {
        return $contact === null ? null : $contact->name.' · '.(PhoneNormalizer::format($contact->phone) ?? $contact->phone);
    }

    public function closedByAiPendingCount(): int
    {
        return AiClosureCounter::count();
    }

    public function select(int $conversationId): void
    {
        $this->dispatch('conversation-selected', conversationId: $conversationId);
    }

    /**
     * The pin icon of a card, as on the board: pins the conversation for the whole team, or takes
     * the pin off (only who pinned may). The icon says what it does, so a stale list never turns a
     * "Fixar" into an unpin.
     */
    public function togglePin(int|string $conversationId, bool $pin): void
    {
        $conversation = Conversation::query()->findOrFail((int) $conversationId);

        try {
            $pin
                ? app(PinConversation::class)->handle($conversation, $this->currentUser())
                : app(UnpinConversation::class)->handle($conversation, $this->currentUser());
        } catch (ConversationActionNotAllowed $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
        }

        unset($this->conversations);
    }

    /**
     * A tap on the pin someone else put: on a phone there is no tooltip to tell who.
     */
    public function showPinOwner(int|string $conversationId): void
    {
        $conversation = Conversation::query()->with('pinnedBy')->findOrFail((int) $conversationId);

        unset($this->conversations);

        if (! $conversation->isPinned()) {
            return;
        }

        Notification::make()
            ->info()
            ->title($conversation->pinnedBy === null ? 'Fixada' : "Fixada por {$conversation->pinnedBy->name}")
            ->body('Só quem fixou pode desafixar.')
            ->send();
    }

    #[On('conversation-updated')]
    #[On('echo-private:{tenantChannel},.conversation.changed')]
    #[On('echo-private:{tenantChannel},.stages.changed')]
    #[On('lara-realtime-reconnected')]
    public function refreshList(): void
    {
        unset($this->conversations, $this->counts);
    }

    /**
     * @return Collection<int, Conversation>
     */
    #[Computed]
    public function conversations(): Collection
    {
        $query = Conversation::query()->with(['contact', 'assignee', 'stage', 'pinnedBy'])->withCount('contactConversations')->withLastDelivery();

        match ($this->normalizeTab($this->tab)) {
            'pendentes' => $query->pendingFor($this->currentUser()),
            'todas' => $query->open(),
            'fechados' => $this->onePerLead($query),
            default => $query->open()->assignedTo($this->currentUser()),
        };

        $term = trim($this->search);

        if ($term !== '') {
            $query->whereHas('contact', function (Builder $contactQuery) use ($term): void {
                $contactQuery->whereLike('name', "%{$term}%")
                    ->orWhereLike('phone', "%{$term}%")
                    ->orWhereHas('phones', fn (Builder $phones): Builder => $phones->whereLike('phone', "%{$term}%"));
            });
        }

        if ($this->normalizeTab($this->tab) === 'fechados') {
            $query->orderByDesc('closed_at');
        } else {
            // Pinned conversations stay on top for the whole team, as on the board; inside each group, the most recent first.
            $query->orderByRaw('pinned_at is null')->orderByRaw('coalesce(last_message_at, opened_at) desc');
        }

        return $query->orderByDesc('id')->get();
    }

    /**
     * Fechados shows leads, not conversations: each lead appears once, with the most recently
     * closed conversation that passes the filter; the earlier ones are in the contact history.
     *
     * @param  Builder<Conversation>  $query
     */
    private function onePerLead(Builder $query): void
    {
        $latestPerContact = Conversation::query()
            ->closed()
            ->when($this->closedFilter === self::CLOSED_BY_AI, fn (Builder $closedQuery) => $closedQuery->closedByAi())
            ->selectRaw('distinct on (contact_id) id')
            ->orderBy('contact_id')
            ->orderByDesc('closed_at')
            ->orderByDesc('id');

        $query
            ->whereIn('id', $latestPerContact)
            ->withCount(['contactConversations as closed_conversations_count' => fn (Builder $closedQuery) => $closedQuery->whereNotNull('closed_at')])
            ->limit(self::CLOSED_LIMIT);
    }

    /**
     * @return array{ativos: int, pendentes: int, todas: int}
     */
    #[Computed]
    public function counts(): array
    {
        return [
            'ativos' => Conversation::query()->open()->assignedTo($this->currentUser())->count(),
            'pendentes' => PendingCounter::count($this->currentUser()),
            'todas' => Conversation::query()->open()->count(),
        ];
    }

    public function render(): View
    {
        return view('livewire.chat.conversation-list');
    }

    private function normalizeTab(string $tab): string
    {
        return in_array($tab, self::TABS, true) ? $tab : 'ativos';
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
