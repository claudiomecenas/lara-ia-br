<?php

namespace App\Filament\Platform\Resources\Companies;

use App\Filament\Platform\Resources\Companies\Pages\ListCompanies;
use App\Filament\Platform\Resources\Companies\Tables\CompaniesTable;
use App\Models\Tenant;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Empresas: every company of the platform. A company is created on the page Nova empresa, and nothing here opens,
 * edits or deletes one: the only thing changed is the monthly cap of its AI. The list reads the central table and never the database of a company.
 */
class CompanyResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static ?string $slug = 'empresas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'empresa';

    protected static ?string $pluralModelLabel = 'empresas';

    protected static ?string $navigationLabel = 'Empresas';

    public static function table(Table $table): Table
    {
        return CompaniesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
        ];
    }
}
