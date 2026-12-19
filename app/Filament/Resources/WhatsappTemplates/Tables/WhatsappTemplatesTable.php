<?php

namespace App\Filament\Resources\WhatsappTemplates\Tables;

use App\Enums\WhatsappTemplateCategory;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WhatsappTemplatesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Modelo')->searchable(),
                TextColumn::make('number.label')->label('Número'),
                TextColumn::make('category')
                    ->label('Categoria')
                    ->badge()
                    ->formatStateUsing(fn (WhatsappTemplateCategory $state): string => $state->label())
                    ->color(fn (WhatsappTemplateCategory $state): string => $state === WhatsappTemplateCategory::Marketing ? 'warning' : 'gray'),
                TextColumn::make('language')->visibleFrom('md')->label('Idioma'),
                TextColumn::make('body')->visibleFrom('lg')->label('Texto')->limit(60),
                IconColumn::make('is_active')->label('Ativa')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->authorizeIndividualRecords(),
                ]),
            ]);
    }
}
