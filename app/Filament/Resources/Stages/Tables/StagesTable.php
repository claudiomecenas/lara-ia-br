<?php

namespace App\Filament\Resources\Stages\Tables;

use App\Models\Conversation;
use App\Models\Stage;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class StagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable(),
                ColorColumn::make('color')
                    ->label('Cor'),
                IconColumn::make('is_active')
                    ->label('Ativa')
                    ->boolean(),
                IconColumn::make('handled_by_ai')->visibleFrom('md')
                    ->label('IA')
                    ->boolean(),
                TextColumn::make('conversations_count')->visibleFrom('md')
                    ->label('Conversas abertas')
                    ->counts(['conversations' => self::openConversations(...)]),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->modalDescription('As conversas fechadas das etapas selecionadas continuam no histórico, sem etapa. Excluir?')
                        ->authorizeIndividualRecords()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            $hasOpenConversations = $records->contains(
                                fn (Model $stage): bool => $stage instanceof Stage && $stage->hasOpenConversations(),
                            );

                            if (! $hasOpenConversations) {
                                return;
                            }

                            Notification::make()
                                ->danger()
                                ->title('Etapa possui conversas abertas')
                                ->body('Mova ou feche as conversas abertas das etapas selecionadas antes de excluí-las.')
                                ->send();

                            $action->cancel();
                        }),
                ]),
            ]);
    }

    /**
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    private static function openConversations(Builder $query): Builder
    {
        return $query->open();
    }
}
