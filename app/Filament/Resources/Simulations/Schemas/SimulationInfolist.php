<?php

namespace App\Filament\Resources\Simulations\Schemas;

use App\Enums\MessageType;
use App\Enums\SimulationVerdict;
use App\Filament\Resources\Simulations\Tables\SimulationsTable;
use App\Models\Message;
use App\Models\Simulation;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SimulationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Simulação')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('created_at')->label('Data')->dateTime('d/m/Y H:i'),
                        TextEntry::make('user.name')->label('Testador'),
                        TextEntry::make('mode')
                            ->label('Começo')
                            ->state(fn (Simulation $record): string => SimulationsTable::start($record)),
                        TextEntry::make('ai_messages')->label('Mensagens da Bela'),
                        TextEntry::make('outcome')
                            ->label('Desfecho')
                            ->badge()
                            ->state(fn (Simulation $record): string => $record->outcome?->label() ?? 'Em andamento'),
                        TextEntry::make('closing_reason')->label('Motivo do fechamento')->placeholder('—'),
                        TextEntry::make('finished_at')->label('Terminada em')->dateTime('d/m/Y H:i')->placeholder('—'),
                        TextEntry::make('verdict')
                            ->label('Avaliação')
                            ->badge()
                            ->formatStateUsing(fn (SimulationVerdict $state): string => $state->label())
                            ->color(fn (SimulationVerdict $state): string => $state === SimulationVerdict::Ok ? 'success' : 'danger')
                            ->placeholder('—'),
                        TextEntry::make('comment')->label('Comentário')->placeholder('—'),
                        TextEntry::make('note')
                            ->label('Nota da Bela')
                            ->state(fn (Simulation $record): string => self::note($record))
                            ->columnSpanFull(),
                    ]),
                Section::make('Conversa')
                    ->schema([
                        ViewEntry::make('transcript')
                            ->hiddenLabel()
                            ->view('filament.resources.simulations.transcript'),
                    ]),
            ]);
    }

    /**
     * The Bela's summary when she closed the conversation, otherwise her last internal note.
     */
    public static function note(Simulation $simulation): string
    {
        $conversation = $simulation->conversation;

        if ($conversation->closed_by_ai && is_string($conversation->summary) && $conversation->summary !== '') {
            return $conversation->summary;
        }

        $note = $conversation->messages()->where('type', MessageType::Note)->latest('id')->get()
            ->reject(fn (Message $message): bool => $message->isTeamNote() || $message->isAlertNote())->pluck('body')->first();

        return is_string($note) && $note !== '' ? $note : '—';
    }
}
