<?php

namespace App\Filament\Resources\ClosingReasons\Tables;

use App\Models\ClosingReason;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class ClosingReasonsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
                TextColumn::make('conversations_count')->visibleFrom('md')->label('Conversas')->counts('conversations'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            $inUse = $records->contains(
                                fn (Model $reason): bool => $reason instanceof ClosingReason && $reason->conversations()->exists(),
                            );

                            if (! $inUse) {
                                return;
                            }

                            Notification::make()
                                ->danger()
                                ->title('Motivo em uso')
                                ->body('Desative o motivo em vez de excluí-lo: há conversas fechadas com ele.')
                                ->send();

                            $action->cancel();
                        }),
                ]),
            ]);
    }
}
