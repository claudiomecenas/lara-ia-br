<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')->visibleFrom('md')
                    ->label('E-mail')
                    ->searchable(),
                TextColumn::make('roles.label')
                    ->label('Papéis')
                    ->badge(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            $includesSelf = $records->contains(
                                fn (Model $user): bool => $user instanceof User && $user->is(auth()->user()),
                            );

                            if (! $includesSelf) {
                                return;
                            }

                            Notification::make()
                                ->danger()
                                ->title('Você não pode excluir o próprio usuário')
                                ->send();

                            $action->cancel();
                        }),
                ]),
            ]);
    }
}
