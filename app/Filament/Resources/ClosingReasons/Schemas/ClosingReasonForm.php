<?php

namespace App\Filament\Resources\ClosingReasons\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ClosingReasonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nome')
                ->required()
                ->maxLength(80)
                ->unique(ignoreRecord: true),
            Toggle::make('is_active')
                ->label('Ativo')
                ->helperText('Motivo inativo não aparece ao fechar, mas continua nas conversas antigas.')
                ->default(true),
        ]);
    }
}
