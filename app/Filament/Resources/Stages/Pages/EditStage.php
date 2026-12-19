<?php

namespace App\Filament\Resources\Stages\Pages;

use App\Filament\Resources\Stages\StageResource;
use App\Models\Stage;
use App\Support\Realtime;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Number;

class EditStage extends EditRecord
{
    protected static string $resource = StageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription(function (Stage $record): string {
                    $closed = $record->closedConversationsCount();

                    return match (true) {
                        $closed === 0 => 'Tem certeza de que deseja excluir esta etapa?',
                        $closed === 1 => '1 conversa fechada desta etapa continua no histórico, sem etapa. Excluir a etapa?',
                        default => Number::format($closed, locale: 'pt_BR').' conversas fechadas desta etapa continuam no histórico, sem etapa. Excluir a etapa?',
                    };
                })
                ->before(function (DeleteAction $action, Stage $record): void {
                    if (! $record->hasOpenConversations()) {
                        return;
                    }

                    Notification::make()
                        ->danger()
                        ->title('Etapa possui conversas abertas')
                        ->body('Mova ou feche as conversas abertas desta etapa antes de excluí-la.')
                        ->send();

                    $action->cancel();
                }),
        ];
    }

    protected function afterSave(): void
    {
        Realtime::stagesChanged();
    }
}
