<?php

namespace App\Filament\Resources\Contacts\Tables;

use App\Actions\Atendimento\StartConversationWithContact;
use App\Enums\ContactSource;
use App\Enums\LaraTransferClientType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Filament\Pages\Chat;
use App\Models\Contact;
use App\Models\User;
use App\Support\BrazilianStates;
use App\Support\LocalTime;
use App\Support\PhoneNormalizer;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContactsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => self::withoutSimulatedContacts($query)->withCount('activeEmails'))
            ->defaultSort('created_at', 'desc')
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

                        return $digits === '' ? $query : $query
                            ->orWhere('phone', 'like', "%{$digits}%")
                            ->orWhereHas('phones', fn (Builder $phones): Builder => $phones->where('phone', 'like', "%{$digits}%"));
                    }),
                TextColumn::make('uf')
                    ->label('UF')
                    ->state(fn (Contact $record): string => $record->ufLabel()),
                TextColumn::make('email')->visibleFrom('lg')
                    ->label('E-mail')
                    ->placeholder('—')
                    ->state(function (Contact $record): ?string {
                        $others = max(0, (int) $record->getAttribute('active_emails_count') - 1);

                        if ($record->email === null) {
                            $count = (int) $record->getAttribute('active_emails_count');

                            return $count === 0 ? null : $count.' e-mails';
                        }

                        return $others === 0 ? $record->email : $record->email.' +'.$others;
                    })
                    ->searchable(),
                TextColumn::make('source')->visibleFrom('lg')
                    ->label('Origem')
                    ->formatStateUsing(fn (ContactSource|string|null $state): string => ($state instanceof ContactSource ? $state : ContactSource::from((string) $state))->label()),
                TextColumn::make('created_at')->visibleFrom('md')
                    ->label('Criado em')
                    ->date('d/m/Y', fn (): string => LocalTime::timezone()) // a date-only column does not follow the panel timezone by itself
                    ->sortable(),
                TextColumn::make('conversations_count')->visibleFrom('md')
                    ->label('Conversas')
                    ->counts('conversations'),
            ])
            ->filters([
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
                SelectFilter::make('source')
                    ->label('Origem')
                    ->options(collect(ContactSource::cases())->mapWithKeys(fn (ContactSource $source): array => [$source->value => $source->label()])->all()),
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
                Filter::make('created_at')
                    ->label('Criado em')
                    ->schema([
                        DatePicker::make('created_from')->label('Criado de'),
                        DatePicker::make('created_until')->label('Criado até'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['created_from'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '>=', LocalTime::dayStart($date)))
                        ->when($data['created_until'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '<=', LocalTime::dayEnd($date)))),
                TernaryFilter::make('has_email')
                    ->label('E-mail')
                    ->trueLabel('Com e-mail')
                    ->falseLabel('Sem e-mail')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereHas('activeEmails'),
                        false: fn (Builder $query): Builder => $query->whereDoesntHave('activeEmails'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                Filter::make('laratransfer_phone_pending')
                    ->label('Telefone pendente no LaraTransfer')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('laratransfer_phone_pending_at')),
                Filter::make('possible_duplicate')
                    ->label('Possível duplicado')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->where(function (Builder $query): void {
                        // The client the sync could not move, and the contact that holds its new number.
                        $query->whereNotNull('laratransfer_phone_conflict_contact_id')
                            ->orWhereIn('contacts.id', Contact::query()->real()->select('laratransfer_phone_conflict_contact_id')->whereNotNull('laratransfer_phone_conflict_contact_id'));
                    })),
                TrashedFilter::make()->label('Lixeira'),
            ])
            ->recordActions([
                Action::make('startConversation')
                    ->label('Iniciar conversa')
                    ->tooltip('Iniciar conversa')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->iconButton()
                    ->visible(fn (Contact $record): bool => ! $record->trashed())
                    ->action(function (Contact $record, Action $action): void {
                        $user = auth()->user();

                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            $conversation = app(StartConversationWithContact::class)->handle($record, $user);
                        } catch (ConversationActionNotAllowed $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();

                            return;
                        }

                        $action->redirect(Chat::getUrl([
                            'conversa' => $conversation->id,
                            'aba' => $conversation->assigned_user_id === $user->id ? 'ativos' : 'todas',
                        ]));
                    }),
                EditAction::make(),
                RestoreAction::make(),
            ]);
    }

    /**
     * The synthetic contacts of the Bela simulator never show up here.
     *
     * @param  Builder<Contact>  $query
     * @return Builder<Contact>
     */
    private static function withoutSimulatedContacts(Builder $query): Builder
    {
        return $query->real();
    }
}
