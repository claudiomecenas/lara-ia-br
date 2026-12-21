<?php

namespace App\Filament\Resources\WhatsappNumbers\Pages;

use App\Actions\Whatsapp\RegisterWhatsappNumber;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Filament\Resources\WhatsappNumbers\WhatsappNumberResource;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateWhatsappNumber extends CreateRecord
{
    protected static string $resource = WhatsappNumberResource::class;

    /**
     * The number is registered by the Action, which also records its id in the central table.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(RegisterWhatsappNumber::class)->handle($data);
        } catch (WhatsappActionNotAllowed $exception) {
            WhatsappNumberResource::notifyNotSaved($exception);

            throw new Halt;
        }
    }
}
