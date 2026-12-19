<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, Role $record): void {
                    if ($record->is_system) {
                        Notification::make()
                            ->danger()
                            ->title('Papel de sistema')
                            ->body('Os papéis iniciais do sistema não podem ser excluídos.')
                            ->send();

                        $action->cancel();

                        return;
                    }

                    if (! $record->users()->exists()) {
                        return;
                    }

                    Notification::make()
                        ->danger()
                        ->title('Papel em uso')
                        ->body('Reatribua os usuários antes de excluir o papel.')
                        ->send();

                    $action->cancel();
                }),
        ];
    }
}
