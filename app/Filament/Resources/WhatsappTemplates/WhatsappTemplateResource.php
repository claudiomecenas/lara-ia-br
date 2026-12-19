<?php

namespace App\Filament\Resources\WhatsappTemplates;

use App\Filament\Resources\WhatsappTemplates\Pages\CreateWhatsappTemplate;
use App\Filament\Resources\WhatsappTemplates\Pages\EditWhatsappTemplate;
use App\Filament\Resources\WhatsappTemplates\Pages\ListWhatsappTemplates;
use App\Filament\Resources\WhatsappTemplates\Schemas\WhatsappTemplateForm;
use App\Filament\Resources\WhatsappTemplates\Tables\WhatsappTemplatesTable;
use App\Models\WhatsappTemplate;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Message templates ("Modelos de mensagens"): templates the owner got approved at Meta, registered
 * here so the team can resume a conversation outside the 24 hour window.
 */
class WhatsappTemplateResource extends Resource
{
    protected static ?string $model = WhatsappTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 37;

    protected static ?string $slug = 'modelos-de-mensagens';

    protected static ?string $modelLabel = 'modelo de mensagem';

    protected static ?string $pluralModelLabel = 'Modelos de mensagens';

    protected static ?string $navigationLabel = 'Modelos de mensagens';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * The number shows in every row and the models are strict.
     *
     * @return Builder<WhatsappTemplate>
     */
    public static function getEloquentQuery(): Builder
    {
        return WhatsappTemplate::query()->with('number');
    }

    public static function form(Schema $schema): Schema
    {
        return WhatsappTemplateForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return WhatsappTemplatesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWhatsappTemplates::route('/'),
            'create' => CreateWhatsappTemplate::route('/create'),
            'edit' => EditWhatsappTemplate::route('/{record}/edit'),
        ];
    }
}
