<?php

namespace App\Filament\Resources\QuickMessages\Pages;

use App\Filament\Resources\QuickMessages\QuickMessageResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditQuickMessage extends EditRecord
{
    protected static string $resource = QuickMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
