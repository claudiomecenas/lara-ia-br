<?php

namespace App\Filament\Resources\ClosingReasons\Pages;

use App\Filament\Resources\ClosingReasons\ClosingReasonResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListClosingReasons extends ListRecords
{
    protected static string $resource = ClosingReasonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
