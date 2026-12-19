<?php

namespace App\Filament\Resources\AiKnowledge\Schemas;

use App\Enums\AiKnowledgeStatus;
use App\Filament\Resources\AiKnowledge\AiKnowledgeResource;
use App\Models\AiKnowledge;
use App\Support\LocalTime;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class AiKnowledgeForm
{
    public const int TITLE_MAX = 100;

    public const int KEYWORDS_MAX = 300;

    /** Every record in force travels with every reply of the AI: short texts keep it cheap and focused. */
    public const int CONTENT_MAX = 1000;

    public static function configure(Schema $schema): Schema
    {
        $ai = AiKnowledgeResource::aiName();

        return $schema->columns(1)->components([
            TextInput::make('title')
                ->label('Título')
                ->helperText('O nome do evento, da campanha ou da temporada, como aparece no anúncio.')
                ->required()
                ->maxLength(self::TITLE_MAX)
                ->dehydrateStateUsing(fn (?string $state): string => trim((string) $state))
                ->rule(fn (?AiKnowledge $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $taken = AiKnowledge::query()
                        ->whereRaw('lower(title) = ?', [Str::lower(trim((string) $value))])
                        ->when($record, fn ($query) => $query->whereKeyNot($record->id))
                        ->exists();

                    if ($taken) {
                        $fail('Já existe um conhecimento com este título.');
                    }
                }),
            TextInput::make('keywords')
                ->label('Palavras-chave')
                ->helperText('Como os clientes costumam chamar, com apelidos e erros comuns, separados por vírgula. Opcional.')
                ->maxLength(self::KEYWORDS_MAX),
            Textarea::make('content')
                ->label("O que a {$ai} deve saber")
                ->helperText("Escreva fatos: o que é, onde, quando e o que muda no atendimento. Não escreva preço nem promessa de vaga: a {$ai} não repassa.")
                ->required()
                ->rows(8)
                ->maxLength(self::CONTENT_MAX)
                ->dehydrateStateUsing(fn (?string $state): string => trim((string) $state))
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (trim((string) $value) === '') {
                        $fail('Escreva o que deve ser ensinado.');
                    }
                }),
            DatePicker::make('expires_on')
                ->label('Vale até')
                ->helperText("Opcional. Depois desse dia a {$ai} deixa de usar este texto.")
                ->format('Y-m-d'),
            Select::make('status')
                ->label('Situação')
                ->options(collect(AiKnowledgeStatus::cases())->mapWithKeys(fn (AiKnowledgeStatus $status): array => [$status->value => $status->label()])->all())
                ->default(AiKnowledgeStatus::Testing->value)
                ->required()
                ->selectablePlaceholder(false)
                ->helperText("Em teste, só o Simulador usa este texto. Ativo, vale para todos os atendimentos da {$ai} a partir da próxima mensagem.")
                ->rule(fn (Get $get, ?AiKnowledge $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                    if (! self::wouldBeInUse($value, $get('expires_on'))) {
                        return;
                    }

                    $others = AiKnowledge::inForce(true)->when($record, fn ($query) => $query->whereKeyNot($record->id))->count();

                    if ($others >= AiKnowledge::IN_USE_LIMIT) {
                        $fail('Já existem '.AiKnowledge::IN_USE_LIMIT.' conhecimentos em uso; desative ou exclua algum.');
                    }
                }),
        ]);
    }

    /** Whether a record saved with this status and this last day would travel to the AI (or to the simulator). */
    private static function wouldBeInUse(mixed $status, mixed $expiresOn): bool
    {
        $status = $status instanceof AiKnowledgeStatus ? $status : AiKnowledgeStatus::tryFrom((string) $status);

        if ($status === null || $status === AiKnowledgeStatus::Inactive) {
            return false;
        }

        return blank($expiresOn) || substr((string) $expiresOn, 0, 10) >= LocalTime::now()->toDateString();
    }
}
