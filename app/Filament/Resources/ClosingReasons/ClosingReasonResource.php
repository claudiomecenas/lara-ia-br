<?php

namespace App\Filament\Resources\ClosingReasons;

use App\Filament\Resources\ClosingReasons\Pages\CreateClosingReason;
use App\Filament\Resources\ClosingReasons\Pages\EditClosingReason;
use App\Filament\Resources\ClosingReasons\Pages\ListClosingReasons;
use App\Filament\Resources\ClosingReasons\Schemas\ClosingReasonForm;
use App\Filament\Resources\ClosingReasons\Tables\ClosingReasonsTable;
use App\Models\ClosingReason;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ClosingReasonResource extends Resource
{
    protected static ?string $model = ClosingReason::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 15;

    protected static ?string $modelLabel = 'motivo de fechamento';

    protected static ?string $pluralModelLabel = 'motivos de fechamento';

    protected static ?string $navigationLabel = 'Motivos de fechamento';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return ClosingReasonForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ClosingReasonsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClosingReasons::route('/'),
            'create' => CreateClosingReason::route('/create'),
            'edit' => EditClosingReason::route('/{record}/edit'),
        ];
    }
}
