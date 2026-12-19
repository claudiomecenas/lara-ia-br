<?php

namespace App\Filament\Resources\Roles\Tables;

use App\Models\Role;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('level')
            ->columns([
                TextColumn::make('label')->label('Nome')->searchable(),
                TextColumn::make('level')->label('Nível')->sortable(),
                IconColumn::make('is_system')->visibleFrom('md')->label('Sistema')->boolean(),
                TextColumn::make('users_count')->visibleFrom('md')->label('Usuários')->counts('users'),
                TextColumn::make('permissions_count')->visibleFrom('md')->label('Permissões')->counts('permissions'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            $blocked = $records->first(
                                fn (Model $role): bool => $role instanceof Role && ($role->is_system || $role->users()->exists()),
                            );

                            if (! $blocked instanceof Role) {
                                return;
                            }

                            Notification::make()
                                ->danger()
                                ->title($blocked->is_system ? 'Papel de sistema' : 'Papel em uso')
                                ->body('Papéis de sistema não podem ser excluídos; reatribua os usuários antes de excluir um papel.')
                                ->send();

                            $action->cancel();
                        }),
                ]),
            ]);
    }
}
