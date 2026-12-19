<?php

namespace App\Filament\Resources\Stages\Schemas;

use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class StageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(100),
                ColorPicker::make('color')
                    ->label('Cor')
                    ->required()
                    ->rules(['regex:/^#[0-9A-Fa-f]{6}$/']),
                Toggle::make('is_active')
                    ->label('Ativa')
                    ->default(true),
                Toggle::make('handled_by_ai')
                    ->label('Atendida pela IA')
                    ->helperText('Conversas nesta etapa ficam com a IA até um atendente iniciar o atendimento humano.')
                    ->live()
                    ->default(false),
                Select::make('users')
                    ->label('Pessoas')
                    ->relationship('users', 'name', fn (Builder $query): Builder => $query->select(['users.id', 'users.name'])->orderBy('users.name'))
                    ->multiple()
                    ->preload()
                    ->helperText('Quem cuida desta etapa: vê os pendentes dela e aparece na transferência. Não limita o que cada um vê.')
                    ->hidden(fn (Get $get): bool => (bool) $get('handled_by_ai')),
            ]);
    }
}
