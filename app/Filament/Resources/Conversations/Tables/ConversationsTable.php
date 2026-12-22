<?php

namespace App\Filament\Resources\Conversations\Tables;

use App\Actions\Atendimento\CloseConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use App\Support\Ai\AiSettings;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ConversationsTable
{
    public static function configure(Table $table): Table
    {
        // Read once per table, and only when a row needs it.
        $aiName = null;

        return $table
            ->defaultSort('last_message_at', 'desc')
            ->columns([
                TextColumn::make('contact.name')
                    ->label('Contato')
                    ->searchable(),
                TextColumn::make('stage.name')
                    ->label('Etapa')
                    ->badge()
                    ->placeholder(Conversation::NO_STAGE_LABEL)
                    ->color(fn (Conversation $record): array|string => $record->stageBadgeColor()),
                TextColumn::make('assignee.name')->visibleFrom('md')
                    ->label('Atendente')
                    ->placeholder('Sem atendente'),
                TextColumn::make('last_message_at')->visibleFrom('md')
                    ->label('Última atividade')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('unread_count')->visibleFrom('md')
                    ->label('Não lidas'),
                TextColumn::make('closed_at')->visibleFrom('lg')
                    ->label('Estado')
                    ->badge()
                    ->state(fn (Conversation $record): string => $record->isOpen() ? 'Aberta' : 'Fechada')
                    ->color(fn (string $state): string => $state === 'Aberta' ? 'success' : 'gray'),
                TextColumn::make('closingReason.name')->visibleFrom('lg')
                    ->label('Motivo')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('closedBy.name')->visibleFrom('lg')
                    ->label('Fechada por')
                    ->state(function (Conversation $record) use (&$aiName): ?string {
                        return $record->wasClosedByAi() ? $aiName ??= AiSettings::name() : $record->closedBy?->name;
                    })
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('stage_id')
                    ->label('Etapa')
                    ->options(fn (): array => Stage::query()->ordered()->pluck('name', 'id')->all()),
                SelectFilter::make('assigned_user_id')
                    ->label('Atendente')
                    ->relationship('assignee', 'name'),
                SelectFilter::make('closing_reason_id')
                    ->label('Motivo')
                    ->options(fn (): array => ClosingReason::query()->ordered()->pluck('name', 'id')->all()),
                TernaryFilter::make('closed')
                    ->label('Estado')
                    ->trueLabel('Fechadas')
                    ->falseLabel('Abertas')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('closed_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('closed_at'),
                    ),
                TernaryFilter::make('closed_by_ai')
                    ->label('Fechada pela IA'),
            ])
            ->recordActions([
                Action::make('close')
                    ->label('Fechar')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->visible(fn (Conversation $record): bool => $record->isOpen())
                    ->modalHeading('Fechar conversa')
                    ->modalSubmitActionLabel('Fechar conversa')
                    ->schema([
                        Select::make('closing_reason_id')
                            ->label('Motivo')
                            ->options(fn (): array => ClosingReason::query()->active()->ordered()->pluck('name', 'id')->all())
                            ->required(),
                        Textarea::make('summary')
                            ->label('Resumo do atendimento')
                            ->rows(5)
                            ->required()
                            ->maxLength(CloseConversation::SUMMARY_MAX),
                    ])
                    ->action(function (Conversation $record, array $data): void {
                        /** @var User $actor */
                        $actor = auth()->user();
                        $reason = ClosingReason::query()->findOrFail((int) $data['closing_reason_id']);

                        try {
                            app(CloseConversation::class)->handle($record, $actor, $reason, (string) $data['summary']);
                        } catch (ConversationActionNotAllowed $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();
                        }
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords(),
                ]),
            ]);
    }
}
