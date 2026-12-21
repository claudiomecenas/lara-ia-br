<?php

namespace App\Filament\Resources\WhatsappNumbers\Pages;

use App\Actions\Whatsapp\DeleteWhatsappNumber;
use App\Actions\Whatsapp\UpdateWhatsappNumber;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Filament\Resources\WhatsappNumbers\WhatsappNumberResource;
use App\Models\WhatsappNumber;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditWhatsappNumber extends EditRecord
{
    protected static string $resource = WhatsappNumberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->using(function (DeleteAction $action, WhatsappNumber $record): bool {
                    try {
                        app(DeleteWhatsappNumber::class)->handle($record);
                    } catch (WhatsappActionNotAllowed $exception) {
                        Notification::make()
                            ->danger()
                            ->title(WhatsappNumberResource::IN_USE_TITLE)
                            ->body($exception->getMessage())
                            ->send();

                        $action->cancel();
                    }

                    return true;
                }),
        ];
    }

    /**
     * The number is changed by the Action, which keeps the central table in step with its id.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $record instanceof WhatsappNumber) {
            return $record;
        }

        try {
            return app(UpdateWhatsappNumber::class)->handle($record, $data);
        } catch (WhatsappActionNotAllowed $exception) {
            WhatsappNumberResource::notifyNotSaved($exception);

            throw new Halt;
        }
    }
}
