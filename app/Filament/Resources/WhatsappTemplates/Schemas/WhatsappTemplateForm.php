<?php

namespace App\Filament\Resources\WhatsappTemplates\Schemas;

use App\Enums\WhatsappTemplateCategory;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class WhatsappTemplateForm
{
    public const string HELP = 'O modelo precisa estar aprovado no Gerenciador do WhatsApp com o mesmo nome e idioma, criado com o tipo de variável "Número". Use {{1}} no texto onde entra o nome do contato e {{2}} onde entra o nome de quem atende; botões de resposta rápida são aceitos. Os modelos do Lara Atende têm o telefone do número como prefixo, por exemplo 11927422521_retomada_atendimento.';

    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Text::make(self::HELP),
            Select::make('whatsapp_number_id')
                ->label('Número')
                ->options(fn (): array => WhatsappNumber::query()->orderBy('label')->pluck('label', 'id')->all())
                ->required(),
            TextInput::make('name')
                ->label('Nome do modelo na Meta')
                ->placeholder('11927422521_retomada_atendimento')
                ->required()
                ->maxLength(100)
                ->regex('/^[a-z0-9_]+$/')
                ->validationMessages(['regex' => 'Use o nome como está na Meta: minúsculas, números e sublinhado.'])
                ->rule(fn (Get $get, ?WhatsappTemplate $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                    $taken = WhatsappTemplate::query()
                        ->where('whatsapp_number_id', $get('whatsapp_number_id'))
                        ->where('name', $value)
                        ->where('language', $get('language'))
                        ->when($record, fn ($query) => $query->whereKeyNot($record->id))
                        ->exists();

                    if ($taken) {
                        $fail('Este número já tem um modelo com este nome e idioma.');
                    }
                }),
            TextInput::make('language')
                ->label('Idioma')
                ->required()
                ->maxLength(10)
                ->default('pt_BR'),
            Select::make('category')
                ->label('Categoria na Meta')
                ->helperText('Como aparece no Gerenciador do WhatsApp. Marketing custa bem mais que Utilidade, e o Chat avisa a equipe disso.')
                ->options(WhatsappTemplateCategory::options())
                ->default(WhatsappTemplateCategory::Utility->value)
                ->selectablePlaceholder(false)
                ->required(),
            Textarea::make('body')
                ->label('Texto aprovado')
                ->helperText('Exatamente como foi aprovado. É o que o Chat mostra como enviado.')
                ->required()
                ->rows(5)
                ->maxLength(1024)
                ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                    $text = is_string($value) ? $value : '';
                    $hasContact = str_contains($text, WhatsappTemplate::NAME_PLACEHOLDER);
                    $hasAttendant = str_contains($text, WhatsappTemplate::ATTENDANT_PLACEHOLDER);

                    if (preg_match('/\{\{\s*(?![12]\s*\}\})[^}]*\}\}/', $text) === 1) {
                        $fail('Só as variáveis {{1}} (nome do contato) e {{2}} (nome de quem atende) são aceitas.');
                    } elseif ($get('uses_contact_name') && ! $hasContact) {
                        $fail('Marque onde entra o nome do contato com {{1}}.');
                    } elseif (! $get('uses_contact_name') && $hasContact) {
                        $fail('O texto tem {{1}}: ligue "Usa o nome do contato".');
                    } elseif ($get('uses_attendant_name') && ! $get('uses_contact_name')) {
                        $fail('Na Meta as variáveis são em sequência: para usar {{2}} o texto precisa ter {{1}}.');
                    } elseif ($get('uses_attendant_name') && ! $hasAttendant) {
                        $fail('Marque onde entra o nome de quem atende com {{2}}.');
                    } elseif (! $get('uses_attendant_name') && $hasAttendant) {
                        $fail('O texto tem {{2}}: ligue "Usa o nome de quem atende".');
                    }
                }),
            Toggle::make('uses_contact_name')
                ->label('Usa o nome do contato')
                ->helperText('Envia o primeiro nome do contato na variável {{1}}.')
                ->default(false),
            Toggle::make('uses_attendant_name')
                ->label('Usa o nome de quem atende')
                ->helperText('Envia o primeiro nome de quem está enviando a mensagem na variável {{2}}.')
                ->default(false),
            Toggle::make('is_active')
                ->label('Ativa')
                ->default(true),
        ]);
    }
}
