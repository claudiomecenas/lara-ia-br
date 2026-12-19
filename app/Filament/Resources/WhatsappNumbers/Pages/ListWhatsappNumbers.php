<?php

namespace App\Filament\Resources\WhatsappNumbers\Pages;

use App\Filament\Resources\WhatsappNumbers\WhatsappNumberResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListWhatsappNumbers extends ListRecords
{
    protected static string $resource = WhatsappNumberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
