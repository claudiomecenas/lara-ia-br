<?php

namespace App\Filament\Resources\QuickMessages;

use App\Filament\Resources\QuickMessages\Pages\CreateQuickMessage;
use App\Filament\Resources\QuickMessages\Pages\EditQuickMessage;
use App\Filament\Resources\QuickMessages\Pages\ListQuickMessages;
use App\Filament\Resources\QuickMessages\Schemas\QuickMessageForm;
use App\Filament\Resources\QuickMessages\Tables\QuickMessagesTable;
use App\Models\QuickMessage;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Quick messages ("Mensagens rápidas"): ready texts of the whole team, used from the bolt of the
 * Chat message field. Anyone in the panel registers and edits; deleting needs the permission.
 */
class QuickMessageResource extends Resource
{
    protected static ?string $model = QuickMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 38;

    protected static ?string $slug = 'mensagens-rapidas';

    protected static ?string $modelLabel = 'mensagem rápida';

    protected static ?string $pluralModelLabel = 'Mensagens rápidas';

    protected static ?string $navigationLabel = 'Mensagens rápidas';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return QuickMessageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return QuickMessagesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuickMessages::route('/'),
            'create' => CreateQuickMessage::route('/create'),
            'edit' => EditQuickMessage::route('/{record}/edit'),
        ];
    }
}
