<?php

namespace App\Filament\Resources\Simulations\Pages;

use App\Filament\Resources\Simulations\SimulationResource;
use App\Filament\Resources\Simulations\Widgets\SimulationStats;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;

class ListSimulations extends ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = SimulationResource::class;

    protected function getHeaderWidgets(): array
    {
        return [
            SimulationStats::class,
        ];
    }
}
