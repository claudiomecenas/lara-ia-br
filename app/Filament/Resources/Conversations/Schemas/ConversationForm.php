<?php

namespace App\Filament\Resources\Conversations\Schemas;

use App\Models\Conversation;
use App\Models\Stage;
use App\Rules\CanonicalPhone;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ConversationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('contact_id')
                    ->label('Contato')
                    ->relationship(name: 'contact', titleAttribute: 'name', modifyQueryUsing: fn (Builder $query): Builder => $query->whereNull('contacts.deleted_at'))
                    ->searchable(['name', 'phone'])
                    ->preload()
                    ->required()
                    ->createOptionForm([
                        TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(150),
                        TextInput::make('phone')
                            ->label('Telefone')
                            ->helperText('Com DDD, ex.: 11 99999-0000.')
                            ->required()
                            ->maxLength(30)
                            ->rule(new CanonicalPhone),
                    ]),
                Select::make('stage_id')
                    ->label('Etapa')
                    ->options(fn (): array => Stage::query()->active()->ordered()->pluck('name', 'id')->all())
                    // A closed conversation whose stage was deleted is saved as it is, without one.
                    ->required(fn (?Conversation $record): bool => $record === null || $record->isOpen() || $record->stage_id !== null),
                Select::make('assigned_user_id')
                    ->label('Atendente')
                    ->relationship(name: 'assignee', titleAttribute: 'name')
                    ->searchable()
                    ->preload()
                    ->nullable(),
                Textarea::make('last_message_preview')
                    ->label('Prévia da última mensagem')
                    ->maxLength(255)
                    ->rows(2)
                    ->nullable(),
                TextInput::make('unread_count')
                    ->label('Não lidas')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->default(0),
                Select::make('closing_reason_id')
                    ->label('Motivo de fechamento')
                    ->relationship(name: 'closingReason', titleAttribute: 'name')
                    ->disabled()
                    ->dehydrated(false)
                    ->visible(fn (?Conversation $record): bool => $record !== null && ! $record->isOpen()),
                Textarea::make('summary')
                    ->label('Resumo do atendimento')
                    ->rows(5)
                    ->disabled()
                    ->dehydrated(false)
                    ->visible(fn (?Conversation $record): bool => $record !== null && ! $record->isOpen()),
            ]);
    }
}
