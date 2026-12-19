<?php

namespace App\Filament\Resources\QuickMessages\Pages;

use App\Filament\Resources\QuickMessages\QuickMessageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListQuickMessages extends ListRecords
{
    protected static string $resource = QuickMessageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
