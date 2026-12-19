<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Support\Realtime;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, User $record): void {
                    if (! $record->is(auth()->user())) {
                        return;
                    }

                    Notification::make()
                        ->danger()
                        ->title('Você não pode excluir o próprio usuário')
                        ->send();

                    $action->cancel();
                }),
        ];
    }

    protected function afterSave(): void
    {
        Realtime::stagesChanged();
    }
}
