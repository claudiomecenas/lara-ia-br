<?php

namespace App\Filament\Resources\WhatsappNumbers;

use App\Filament\Resources\WhatsappNumbers\Pages\CreateWhatsappNumber;
use App\Filament\Resources\WhatsappNumbers\Pages\EditWhatsappNumber;
use App\Filament\Resources\WhatsappNumbers\Pages\ListWhatsappNumbers;
use App\Filament\Resources\WhatsappNumbers\Schemas\WhatsappNumberForm;
use App\Filament\Resources\WhatsappNumbers\Tables\WhatsappNumbersTable;
use App\Models\WhatsappNumber;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The WhatsApp numbers of the company on the Meta Cloud API. They are data: the owner registers
 * each number with the id Meta gives it.
 */
class WhatsappNumberResource extends Resource
{
    public const string IN_USE_TITLE = 'Número em uso';

    public const string IN_USE_BODY = 'Desative o número em vez de excluí-lo: há conversas ou mensagens de retomada ligadas a ele.';

    protected static ?string $model = WhatsappNumber::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 36;

    protected static ?string $slug = 'numeros-whatsapp';

    protected static ?string $modelLabel = 'número do WhatsApp';

    protected static ?string $pluralModelLabel = 'Números do WhatsApp';

    protected static ?string $navigationLabel = 'Números do WhatsApp';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'label';

    public static function form(Schema $schema): Schema
    {
        return WhatsappNumberForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WhatsappNumbersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWhatsappNumbers::route('/'),
            'create' => CreateWhatsappNumber::route('/create'),
            'edit' => EditWhatsappNumber::route('/{record}/edit'),
        ];
    }
}
