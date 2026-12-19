<?php

namespace App\Filament\Resources\WhatsappNumbers\Pages;

use App\Filament\Resources\WhatsappNumbers\WhatsappNumberResource;
use App\Models\WhatsappNumber;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditWhatsappNumber extends EditRecord
{
    protected static string $resource = WhatsappNumberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, WhatsappNumber $record): void {
                    if (! $record->isInUse()) {
                        return;
                    }

                    Notification::make()
                        ->danger()
                        ->title(WhatsappNumberResource::IN_USE_TITLE)
                        ->body(WhatsappNumberResource::IN_USE_BODY)
                        ->send();

                    $action->cancel();
                }),
        ];
    }
}
