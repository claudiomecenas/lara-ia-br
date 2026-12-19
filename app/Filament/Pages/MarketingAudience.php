<?php

namespace App\Filament\Pages;

use App\Enums\ContactSource;
use App\Enums\LaraTransferClientType;
use App\Enums\MarketingConsent;
use App\Filament\Pages\Widgets\MarketingAudienceStats;
use App\Models\Contact;
use App\Models\Conversation;
use App\Support\BrazilianStates;
use App\Support\LocalTime;
use App\Support\MarketingEmailExport;
use App\Support\PhoneNormalizer;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * The marketing audience: real contacts (conversation or not) that did not refuse offers, filterable
 * by email, LaraTransfer client, type, trips, state, conversation and source. A pending alert on the
 * bell keeps a contact out of "Sem e-mail"; a suspected typo from the history run (no bell) stays in.
 */
class MarketingAudience extends Page implements HasTable
{
    use ExposesTableToWidgets;
    use InteractsWithTable;

    private const string LAST_ACTIVITY = 'max(coalesce(last_message_at, opened_at))';

    /** Read by ExposesTableToWidgets; this page has neither tabs nor a parent record. */
    public ?string $activeTab = null;

    public mixed $parentRecord = null;

    /** @var array<string, mixed>|null */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Marketing';

    protected static ?string $navigationLabel = 'Público';

    protected static ?string $title = 'Público';

    protected static ?string $slug = 'marketing/publico';

    protected string $view = 'filament.pages.marketing-audience';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Contact::class) ?? false;
    }

    protected function getHeaderWidgets(): array
    {
        return [MarketingAudienceStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Exportar e-mails (CSV)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn (): StreamedResponse => response()->streamDownload(
                    MarketingEmailExport::stream($this->getFilteredTableQuery()),
                    MarketingEmailExport::fileName($this->clientFilterState()),
                    ['Content-Type' => 'text/csv; charset=UTF-8'],
                ))
                ->visible(fn (): bool => auth()->user()?->can('exportContacts', Contact::class) ?? false),
        ];
    }

    /**
     * The "Cliente" filter as the file name needs it: true, false or none.
     */
    private function clientFilterState(): ?bool
    {
        $value = $this->tableFilters['client']['value'] ?? null;

        return match (true) {
            $value === true, $value === 1, $value === '1', $value === 'true' => true,
            $value === false, $value === 0, $value === '0', $value === 'false' => false,
            default => null,
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->baseQuery())
            ->defaultSort('last_activity_at', 'desc')
            ->paginationPageOptions([50, 100, 200])
            ->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable(),
                TextColumn::make('phone')
                    ->label('Telefone')
                    ->formatStateUsing(fn (string $state): string => PhoneNormalizer::format($state) ?? $state)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $digits = PhoneNormalizer::digits($search);

                        return $digits === '' ? $query : $query->orWhere('contacts.phone', 'like', "%{$digits}%");
                    }),
                TextColumn::make('email')
                    ->label('E-mail')
                    ->placeholder('—')
                    ->state(function (Contact $record): ?string {
                        $count = (int) $record->getAttribute('active_emails_count');

                        if ($record->email === null) {
                            return $count === 0 ? null : $count.' e-mails';
                        }

                        return $count > 1 ? $record->email.' +'.($count - 1) : $record->email;
                    }),
                TextColumn::make('laratransfer_client_type')
                    ->label('Cliente')
                    ->state(fn (Contact $record): string => $record->laratransfer_client_id === null
                        ? '—'
                        : ($record->laratransfer_client_type?->label() ?? 'Cliente')),
                TextColumn::make('laratransfer_transfers')
                    ->label('Transfers')
                    ->placeholder('—'),
                TextColumn::make('uf')
                    ->label('UF')
                    ->state(fn (Contact $record): string => $record->ufLabel()),
                TextColumn::make('last_activity_at')
                    ->label('Última conversa')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw('last_activity_at '.($direction === 'asc' ? 'asc' : 'desc').' nulls last'))
                    ->formatStateUsing(fn (?string $state): ?string => $state === null
                        ? null
                        : LocalTime::format(CarbonImmutable::parse($state, 'UTC'), 'd/m/Y H:i')),
            ])
            ->filters([
                TernaryFilter::make('email')
                    ->label('E-mail')
                    ->trueLabel('Com e-mail')
                    ->falseLabel('Sem e-mail')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas('activeEmails'),
                        // only alerts that ring the bell keep a contact out; a typo from the history run stays listed
                        false: fn (Builder $query): Builder => $query
                            ->whereDoesntHave('activeEmails')
                            ->whereDoesntHave('emails', fn (Builder $emails) => $emails->scopes('pendingAlert')),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                TernaryFilter::make('client')
                    ->label('Cliente')
                    ->trueLabel('Clientes')
                    ->falseLabel('Não clientes')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->scopes('client'),
                        false: fn (Builder $query): Builder => $query->scopes('notClient'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                SelectFilter::make('client_type')
                    ->label('Tipo de cliente')
                    ->multiple()
                    ->options(
                        collect(LaraTransferClientType::cases())
                            ->mapWithKeys(fn (LaraTransferClientType $type): array => [$type->value => $type->label()])
                            ->all() + ['none' => 'Sem tipo'],
                    )
                    ->query(function (Builder $query, array $data): Builder {
                        /** @var list<string> $values */
                        $values = $data['values'] ?? [];

                        if ($values === []) {
                            return $query;
                        }

                        $types = array_values(array_diff($values, ['none']));

                        return $query->scopes('client')->where(function (Builder $query) use ($types, $values): void {
                            if ($types !== []) {
                                $query->whereIn('laratransfer_client_type', $types);
                            }
                            if (in_array('none', $values, true)) {
                                $query->orWhereNull('laratransfer_client_type');
                            }
                        });
                    }),
                TernaryFilter::make('traveled')
                    ->label('Já viajou')
                    ->trueLabel('Sim')
                    ->falseLabel('Não')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->scopes('traveled'),
                        false: fn (Builder $query): Builder => $query->scopes('notTraveled'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                SelectFilter::make('uf')
                    ->label('UF')
                    ->multiple()
                    ->options(BrazilianStates::all() + ['exterior' => 'Exterior'])
                    ->query(function (Builder $query, array $data): Builder {
                        /** @var list<string> $values */
                        $values = $data['values'] ?? [];
                        if ($values === []) {
                            return $query;
                        }

                        return $query->where(function (Builder $query) use ($values): void {
                            $states = array_values(array_diff($values, ['exterior']));
                            if ($states !== []) {
                                $query->whereIn('uf', $states);
                            }
                            if (in_array('exterior', $values, true)) {
                                $query->orWhere('phone', 'not like', '+55%');
                            }
                        });
                    }),
                SelectFilter::make('talked')
                    ->label('Conversou aqui')
                    ->options([
                        '30' => 'Nos últimos 30 dias',
                        '90' => 'Nos últimos 90 dias',
                        '365' => 'Nos últimos 365 dias',
                        'ever' => 'Já conversou',
                        'never' => 'Nunca conversou',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        return match (true) {
                            $value === 'ever' => $query->whereHas('conversations'),
                            $value === 'never' => $query->whereDoesntHave('conversations'),
                            in_array($value, ['30', '90', '365'], true) => $this->talkedSince($query, (int) $value),
                            default => $query,
                        };
                    }),
                SelectFilter::make('source')
                    ->label('Origem')
                    ->options(collect(ContactSource::cases())
                        ->reject(fn (ContactSource $source): bool => $source === ContactSource::Simulation)
                        ->mapWithKeys(fn (ContactSource $source): array => [$source->value => $source->label()])
                        ->all()),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Abrir conversa')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->visible(fn (Contact $record): bool => $record->getAttribute('last_activity_at') !== null)
                    ->url(fn (Contact $record): string => Chat::getUrl(['conversa' => $this->latestConversationId($record)])),
            ])
            ->emptyStateHeading('Nenhum contato neste filtro')
            ->emptyStateDescription('Mude os filtros ou a busca para ver outros contatos.');
    }

    /**
     * @param  Builder<Contact>  $query
     * @return Builder<Contact>
     */
    private function talkedSince(Builder $query, int $days): Builder
    {
        $since = LocalTime::dayStart(LocalTime::now()->subDays($days)->toDateString());

        // the latest activity is at or after the cut exactly when some real conversation is
        return $query->whereHas('conversations', fn (Builder $conversations) => $conversations
            ->whereRaw('coalesce(last_message_at, opened_at) >= ?', [$since->format('Y-m-d H:i:s')]));
    }

    /**
     * @return Builder<Contact>
     */
    private function baseQuery(): Builder
    {
        return Contact::query()
            ->real() // the SoftDeletes scope keeps the trash out
            ->where('marketing_consent', '!=', MarketingConsent::Refused->value)
            ->select('contacts.*')
            ->withCount('activeEmails')
            ->selectSub(self::lastActivityQuery(), 'last_activity_at');
    }

    /**
     * Latest activity over the contact's real conversations, tied to the outer contacts row.
     *
     * @return Builder<Conversation>
     */
    private static function lastActivityQuery(): Builder
    {
        return Conversation::query()
            ->selectRaw(self::LAST_ACTIVITY)
            ->whereColumn('conversations.contact_id', 'contacts.id');
    }

    private function latestConversationId(Contact $contact): int
    {
        return (int) Conversation::query()
            ->where('contact_id', $contact->id)
            ->orderByRaw('coalesce(last_message_at, opened_at) desc')
            ->orderByDesc('id')
            ->value('id');
    }
}
