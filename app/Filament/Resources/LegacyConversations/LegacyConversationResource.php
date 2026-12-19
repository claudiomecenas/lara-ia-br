<?php

namespace App\Filament\Resources\LegacyConversations;

use App\Enums\Permission;
use App\Filament\Resources\LegacyConversations\Pages\ListLegacyConversations;
use App\Filament\Resources\LegacyConversations\Pages\ViewLegacyConversation;
use App\Filament\Resources\LegacyConversations\Schemas\LegacyConversationInfolist;
use App\Filament\Resources\LegacyConversations\Tables\LegacyConversationsTable;
use App\Models\Conversation;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * The tickets imported from the JetSales, to consult in an audit: read only, for who holds the
 * permission. The same conversations show in the contact history of the Chat for everyone.
 */
class LegacyConversationResource extends Resource
{
    public const array STATUSES = ['open' => 'Aberto', 'pending' => 'Pendente', 'closed' => 'Fechado'];

    protected static ?string $model = Conversation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 35;

    protected static ?string $slug = 'legado';

    protected static ?string $modelLabel = 'atendimento do legado';

    protected static ?string $pluralModelLabel = 'Legado';

    protected static ?string $navigationLabel = 'Legado';

    public static function canViewAny(): bool
    {
        return auth()->user()?->can(Permission::ViewLegacy->value) ?? false;
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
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
     * Only the legacy; contact, stage and owner show in every row and the models are strict.
     *
     * @return Builder<Conversation>
     */
    public static function getEloquentQuery(): Builder
    {
        return Conversation::legacyOnly()->with(['contact', 'stage', 'assignee'])->withCount('messages');
    }

    public static function infolist(Schema $schema): Schema
    {
        return LegacyConversationInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LegacyConversationsTable::configure($table);
    }

    public static function statusLabel(?string $status): string
    {
        return self::STATUSES[$status ?? ''] ?? '—';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLegacyConversations::route('/'),
            'view' => ViewLegacyConversation::route('/{record}'),
        ];
    }
}
