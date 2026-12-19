<?php

namespace App\Filament\Resources\QuickMessages\Tables;

use App\Models\QuickMessage;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class QuickMessagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('title')
            ->columns([
                TextColumn::make('title')->label('Título')->searchable()->sortable(),
                // Served by the app route, never the signed S3 address.
                ImageColumn::make('first_image')
                    ->visibleFrom('lg')
                    ->label('Imagem')
                    ->getStateUsing(fn (QuickMessage $record): ?string => $record->hasImages() ? route('quick-messages.image', [$record, 0]) : null)
                    ->imageSize(40),
                TextColumn::make('body')->visibleFrom('lg')->label('Mensagem')->limit(60)->searchable()
                    ->placeholder('Só imagem'),
                IconColumn::make('is_active')->label('Ativa')->boolean(),
                TextColumn::make('updated_at')->visibleFrom('lg')->label('Atualizada em')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Ativa'),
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
