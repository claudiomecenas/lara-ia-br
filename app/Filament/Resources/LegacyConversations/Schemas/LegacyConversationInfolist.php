<?php

namespace App\Filament\Resources\LegacyConversations\Schemas;

use App\Filament\Resources\LegacyConversations\LegacyConversationResource;
use App\Livewire\Legacy\LegacyThread;
use App\Models\Conversation;
use App\Support\PhoneNormalizer;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LegacyConversationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Atendimento no JetSales')
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema([
                        TextEntry::make('contact.name')->label('Contato'),
                        TextEntry::make('contact.phone')
                            ->label('Telefone')
                            ->formatStateUsing(fn (string $state): string => PhoneNormalizer::format($state) ?? $state),
                        TextEntry::make('jetsales_status')
                            ->label('Situação no JetSales')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => LegacyConversationResource::statusLabel($state))
                            ->color(fn (?string $state): string => $state === 'closed' ? 'gray' : 'warning'),
                        TextEntry::make('stage.name')->label('Etapa')->placeholder(Conversation::NO_STAGE_LABEL),
                        TextEntry::make('assignee.name')->label('Responsável')->placeholder('—'),
                        TextEntry::make('messages_count')->label('Mensagens')->numeric(),
                        TextEntry::make('opened_at')->label('Aberta em')->dateTime('d/m/Y H:i'),
                        TextEntry::make('closed_at')->label('Fechada em')->dateTime('d/m/Y H:i'),
                    ]),
                Section::make('Conversa')
                    ->schema([
                        Livewire::make(LegacyThread::class, fn (Conversation $record): array => ['conversationId' => $record->id])
                            ->key('legacy-thread'),
                    ]),
            ]);
    }
}
