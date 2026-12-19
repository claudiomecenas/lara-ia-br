<?php

namespace App\Filament\Resources\ClosingReasons\Pages;

use App\Filament\Resources\ClosingReasons\ClosingReasonResource;
use App\Models\ClosingReason;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditClosingReason extends EditRecord
{
    protected static string $resource = ClosingReasonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, ClosingReason $record): void {
                    if (! $record->conversations()->exists()) {
                        return;
                    }

                    Notification::make()
                        ->danger()
                        ->title('Motivo em uso')
                        ->body('Desative o motivo em vez de excluí-lo: há conversas fechadas com ele.')
                        ->send();

                    $action->cancel();
                }),
        ];
    }
}
