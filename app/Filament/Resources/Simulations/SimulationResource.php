<?php

namespace App\Filament\Resources\Simulations;

use App\Filament\Resources\Simulations\Pages\ListSimulations;
use App\Filament\Resources\Simulations\Pages\ViewSimulation;
use App\Filament\Resources\Simulations\Schemas\SimulationInfolist;
use App\Filament\Resources\Simulations\Tables\SimulationsTable;
use App\Filament\Resources\Simulations\Widgets\SimulationStats;
use App\Models\Simulation;
use App\Support\Ai\AiSettings;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The record of every test of the AI: read only, for everyone in the panel.
 */
class SimulationResource extends Resource
{
    protected static ?string $model = Simulation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'simulacoes';

    protected static ?string $modelLabel = 'simulação';

    protected static ?string $pluralModelLabel = 'simulações';

    protected static ?string $navigationLabel = 'Simulações';

    /** The menu group carries the name the AI answers by, the same value the panel registers. */
    public static function getNavigationGroup(): string
    {
        return AiSettings::name();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /**
     * The tester shows in every row; loaded up front because the models are strict.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    public static function infolist(Schema $schema): Schema
    {
        return SimulationInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SimulationsTable::configure($table);
    }

    public static function getWidgets(): array
    {
        return [
            SimulationStats::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSimulations::route('/'),
            'view' => ViewSimulation::route('/{record}'),
        ];
    }
}
