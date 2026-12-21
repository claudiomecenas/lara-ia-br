<?php

namespace App\Filament\Resources\WhatsappNumbers\Schemas;

use App\Models\WhatsappNumber;
use App\Support\PhoneNormalizer;
use App\Support\WhatsappNumberRegistry;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class WhatsappNumberForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('label')
                ->label('Nome')
                ->helperText('Nome interno, por exemplo "Principal" ou "Campanhas".')
                ->required()
                ->maxLength(60),
            TextInput::make('phone')
                ->label('Telefone')
                ->extraInputAttributes(['inputmode' => 'tel'])
                ->required()
                ->maxLength(30)
                ->formatStateUsing(fn (?string $state): ?string => PhoneNormalizer::format($state) ?? $state)
                ->rule(fn (?WhatsappNumber $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $canonical = PhoneNormalizer::key(is_string($value) ? $value : null);

                    if ($canonical === null) {
                        $fail('Telefone inválido. Informe com DDD, por exemplo (11) 99999-0000.');

                        return;
                    }

                    if (WhatsappNumber::query()->where('phone', $canonical)->when($record, fn ($query) => $query->whereKeyNot($record->id))->exists()) {
                        $fail('Este telefone já está cadastrado.');
                    }
                }),
            TextInput::make('phone_number_id')
                ->label('Id do número na Meta')
                ->helperText('O "Identificação do número de telefone" que aparece no Gerenciador do WhatsApp, em Configuração da API.')
                ->required()
                ->maxLength(40)
                ->regex('/^\d+$/')
                ->validationMessages(['regex' => 'O id do número tem só dígitos.'])
                ->unique(ignoreRecord: true)
                ->rule(fn (?WhatsappNumber $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    // Only a new id is checked: keeping the id the number already has is never refused here.
                    if (! is_string($value) || preg_match('/^\d+$/', $value) !== 1 || $value === $record?->phone_number_id) {
                        return;
                    }

                    if (WhatsappNumberRegistry::isTakenByAnother($value)) {
                        $fail(WhatsappNumberRegistry::TAKEN);
                    }
                }),
            Toggle::make('is_active')
                ->label('Ativo')
                ->helperText('Número inativo não recebe nem envia mensagens pelo painel.')
                ->default(true),
            Toggle::make('is_default')
                ->label('Padrão')
                ->helperText('Por ele saem as conversas que ainda não têm número, como as abertas pela equipe.')
                ->default(fn (): bool => WhatsappNumber::default() === null)
                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                    if ($value && ! $get('is_active')) {
                        $fail('O número padrão precisa estar ativo.');
                    }
                }),
        ]);
    }
}
