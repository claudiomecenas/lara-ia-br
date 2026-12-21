<?php

namespace App\Filament\Resources\WhatsappNumbers\Tables;

use App\Actions\Whatsapp\DeleteWhatsappNumber;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Filament\Resources\WhatsappNumbers\WhatsappNumberResource;
use App\Models\WhatsappNumber;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class WhatsappNumbersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('label')
            ->columns([
                TextColumn::make('label')->label('Nome')->searchable(),
                TextColumn::make('phone')
                    ->label('Telefone')
                    ->state(fn (WhatsappNumber $record): string => $record->formattedPhone()),
                TextColumn::make('phone_number_id')->visibleFrom('lg')->label('Id na Meta')->copyable(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
                IconColumn::make('is_default')->label('Padrão')->boolean(),
                TextColumn::make('conversations_count')->visibleFrom('md')->label('Conversas')->counts('conversations')->numeric(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            $inUse = $records->contains(fn (Model $number): bool => $number instanceof WhatsappNumber && $number->isInUse());

                            if (! $inUse) {
                                return;
                            }

                            Notification::make()
                                ->danger()
                                ->title(WhatsappNumberResource::IN_USE_TITLE)
                                ->body(WhatsappNumberResource::IN_USE_BODY)
                                ->send();

                            $action->cancel();
                        })
                        ->using(function (DeleteBulkAction $action, Collection $records): void {
                            foreach ($records as $number) {
                                if (! $number instanceof WhatsappNumber) {
                                    continue;
                                }

                                try {
                                    app(DeleteWhatsappNumber::class)->handle($number);
                                } catch (WhatsappActionNotAllowed $exception) {
                                    $action->reportBulkProcessingFailure('not_allowed', $exception->getMessage());
                                }
                            }
                        }),
                ]),
            ]);
    }
}
