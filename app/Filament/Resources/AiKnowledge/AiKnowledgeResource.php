<?php

namespace App\Filament\Resources\AiKnowledge;

use App\Filament\Resources\AiKnowledge\Pages\CreateAiKnowledge;
use App\Filament\Resources\AiKnowledge\Pages\EditAiKnowledge;
use App\Filament\Resources\AiKnowledge\Pages\ListAiKnowledge;
use App\Filament\Resources\AiKnowledge\Schemas\AiKnowledgeForm;
use App\Filament\Resources\AiKnowledge\Tables\AiKnowledgeTable;
use App\Models\AiKnowledge;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * What the team teaches the AI ("Conhecimento da Bela"): facts about campaigns, events and seasons
 * that reach the AI with every conversation. Only who holds the permission to teach the AI sees it.
 */
class AiKnowledgeResource extends Resource
{
    protected static ?string $model = AiKnowledge::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 39;

    protected static ?string $slug = 'conhecimento-da-ia';

    protected static ?string $modelLabel = 'conhecimento';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'title';

    /** The name the AI answers by ("Bela"), from the configuration like everywhere else in the panel. */
    public static function aiName(): string
    {
        return (string) config('services.n8n.ai_name');
    }

    public static function getNavigationLabel(): string
    {
        return 'Conhecimento da '.self::aiName();
    }

    public static function getPluralModelLabel(): string
    {
        return self::getNavigationLabel();
    }

    public static function form(Schema $schema): Schema
    {
        return AiKnowledgeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AiKnowledgeTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAiKnowledge::route('/'),
            'create' => CreateAiKnowledge::route('/create'),
            'edit' => EditAiKnowledge::route('/{record}/edit'),
        ];
    }
}
