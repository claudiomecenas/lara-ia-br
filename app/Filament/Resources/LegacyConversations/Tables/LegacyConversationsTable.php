<?php

namespace App\Filament\Resources\LegacyConversations\Tables;

use App\Filament\Resources\LegacyConversations\LegacyConversationResource;
use App\Models\Conversation;
use App\Support\LocalTime;
use App\Support\PhoneNormalizer;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LegacyConversationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query): Builder => $query->orderByRaw('last_message_at desc nulls last')->orderByDesc('id'))
            ->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('contact.name')
                    ->label('Contato')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->orWhereHas(
                        'contact',
                        function (Builder $contact) use ($search): void {
                            $digits = PhoneNormalizer::digits($search);

                            $contact->where(fn (Builder $match) => $match
                                ->whereLike('name', "%{$search}%")
                                ->when($digits !== '', fn (Builder $phone) => $phone->orWhereLike('phone', "%{$digits}%")));
                        },
                    )),
                TextColumn::make('contact.phone')->visibleFrom('md')
                    ->label('Telefone')
                    ->formatStateUsing(fn (string $state): string => PhoneNormalizer::format($state) ?? $state),
                TextColumn::make('stage.name')->visibleFrom('lg')
                    ->label('Etapa')
                    ->placeholder(Conversation::NO_STAGE_LABEL),
                TextColumn::make('assignee.name')->visibleFrom('lg')
                    ->label('Responsável')
                    ->placeholder('—'),
                TextColumn::make('jetsales_status')
                    ->label('Situação no JetSales')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => LegacyConversationResource::statusLabel($state))
                    ->color(fn (?string $state): string => $state === 'closed' ? 'gray' : 'warning'),
                TextColumn::make('opened_at')
                    ->label('Aberta em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('closed_at')->visibleFrom('lg')
                    ->label('Fechada em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('messages_count')->visibleFrom('md')
                    ->label('Mensagens')
                    ->numeric()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('stage_id')
                    ->label('Etapa')
                    ->relationship('stage', 'name'),
                SelectFilter::make('assigned_user_id')
                    ->label('Responsável')
                    ->relationship('assignee', 'name'),
                SelectFilter::make('jetsales_status')
                    ->label('Situação no JetSales')
                    ->options(LegacyConversationResource::STATUSES),
                Filter::make('period')
                    ->label('Período')
                    ->schema([
                        DatePicker::make('from')->label('Aberta de'),
                        DatePicker::make('until')->label('Aberta até'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->where('opened_at', '>=', LocalTime::dayStart($date)))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->where('opened_at', '<=', LocalTime::dayEnd($date)))),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
