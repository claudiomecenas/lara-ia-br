<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Enums\Permission;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class RoleInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('label')->label('Nome'),
                TextEntry::make('name')->label('Chave'),
                TextEntry::make('level')->label('Nível'),
                IconEntry::make('is_system')->label('Papel de sistema')->boolean(),
                TextEntry::make('permissions.name')
                    ->label('Permissões')
                    ->badge()
                    ->placeholder('Nenhuma')
                    ->formatStateUsing(fn (string $state): string => Permission::tryFrom($state)?->label() ?? $state),
            ]);
    }
}
