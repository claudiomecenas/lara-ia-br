<?php

namespace App\Filament\Resources\Contacts\Schemas;

use App\Actions\Contacts\UpdateContactProfile;
use App\Enums\ContactPersonType;
use App\Enums\ContactPhoneKind;
use App\Enums\MarketingConsent;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Models\Contact;
use App\Rules\CanonicalPhone;
use App\Support\BrazilianStates;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ContactForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                ...self::entryFields(),
                Select::make('uf')
                    ->label('UF')
                    ->options(BrazilianStates::all())
                    ->searchable()
                    ->placeholder(fn (?Contact $record): string => 'Pelo DDD ('.self::areaLabel($record).')')
                    ->helperText('Deixe em branco para usar o estado do DDD.'),
                TextInput::make('city')
                    ->label('Cidade')
                    ->maxLength(UpdateContactProfile::CITY_MAX),
                Select::make('person_type')
                    ->label('Tipo')
                    ->options(collect(ContactPersonType::cases())->mapWithKeys(fn (ContactPersonType $type): array => [$type->value => $type->label()])->all())
                    ->placeholder('Não informado'),
                DatePicker::make('birthday')
                    ->label('Aniversário')
                    ->native(false)
                    ->maxDate(fn (): string => LocalTime::now()->format('Y-m-d')),
                Select::make('marketing_consent')
                    ->label('Aceita receber ofertas')
                    ->options(collect(MarketingConsent::cases())->mapWithKeys(fn (MarketingConsent $consent): array => [$consent->value => $consent->label()])->all())
                    ->default(MarketingConsent::Unknown->value)
                    ->required()
                    ->selectablePlaceholder(false),
                Section::make('E-mails')
                    ->description('Para acrescentar, use o campo E-mail acima ou o cadastro no Chat.')
                    ->schema([
                        View::make('filament.resources.contacts.emails'),
                    ])
                    ->visible(fn (?Contact $record): bool => $record !== null),
                Section::make('Outros números')
                    ->key('other_phones')
                    ->description('Números antigos e outros números do mesmo cliente.')
                    ->afterHeader([
                        Action::make('addPhone')
                            ->label('Acrescentar número')
                            ->icon(Heroicon::OutlinedPlus)
                            ->color('gray')
                            ->size('sm')
                            ->visible(fn (): bool => self::canMerge())
                            ->modalHeading('Acrescentar número')
                            ->modalSubmitActionLabel('Acrescentar')
                            ->schema([
                                TextInput::make('phone')
                                    ->label('Número')
                                    ->tel()
                                    ->required()
                                    ->maxLength(30),
                                Select::make('kind')
                                    ->label('O número é')
                                    ->options(collect(ContactPhoneKind::cases())->mapWithKeys(fn (ContactPhoneKind $kind): array => [$kind->value => $kind->label()])->all())
                                    ->default(ContactPhoneKind::Other->value)
                                    ->required()
                                    ->selectablePlaceholder(false),
                            ])
                            ->action(function (array $data, EditContact $livewire, Action $action): void {
                                $kind = ContactPhoneKind::tryFrom((string) ($data['kind'] ?? '')) ?? ContactPhoneKind::Other;

                                if (! $livewire->addPhone((string) ($data['phone'] ?? ''), $kind)) {
                                    $action->halt();
                                }
                            }),
                    ])
                    ->schema([
                        View::make('filament.resources.contacts.phones'),
                    ])
                    ->visible(fn (?Contact $record): bool => $record !== null),
                Placeholder::make('source_info')
                    ->label('Origem')
                    ->content(fn (?Contact $record): string => $record?->source->label() ?? '—')
                    ->visible(fn (?Contact $record): bool => $record !== null),
                Placeholder::make('created_info')
                    ->label('Criado em')
                    ->content(fn (?Contact $record): string => LocalTime::format($record?->created_at, 'd/m/Y H:i') ?? '—')
                    ->visible(fn (?Contact $record): bool => $record !== null),
            ]);
    }

    public static function isClient(?Contact $record): bool
    {
        return $record?->laratransfer_client_id !== null;
    }

    /** The phone of a LaraTransfer client changes only with the merge permission. */
    public static function phoneLocked(?Contact $record): bool
    {
        return self::isClient($record) && ! self::canMerge();
    }

    public static function canMerge(): bool
    {
        return auth()->user()?->can('merge', Contact::class) ?? false;
    }

    /** The state the phone's area code gives; foreign numbers read "Exterior". */
    private static function areaLabel(?Contact $record): string
    {
        if ($record === null) {
            return '—';
        }

        return BrazilianStates::fromPhone($record->phone) ?? (str_starts_with($record->phone, '+55') ? '—' : 'Exterior');
    }

    /**
     * What someone types to register a contact. Shared with the "Nova conversa" dialog of the
     * Chat, so the two forms never drift apart.
     *
     * @return list<TextInput>
     */
    public static function entryFields(): array
    {
        return [
            TextInput::make('name')
                ->label('Nome')
                ->required()
                ->maxLength(UpdateContactProfile::NAME_MAX),
            TextInput::make('phone')
                ->label('Telefone')
                ->helperText(fn (?Contact $record): string => self::phoneLocked($record)
                    ? 'Cliente do LaraTransfer: a gerência troca o telefone.'
                    : 'Com DDD, ex.: 11 99999-0000. Salvo no formato internacional (+5511999990000).')
                ->disabled(fn (?Contact $record): bool => self::phoneLocked($record))
                ->dehydrated(fn (?Contact $record): bool => ! self::phoneLocked($record))
                ->required()
                ->maxLength(30)
                // A client's phone changes through ChangeContactPhone, whose refusals say to merge the contacts.
                ->rule(fn (?Contact $record): CanonicalPhone => new CanonicalPhone($record?->id, unique: ! self::isClient($record))),
            TextInput::make('email')
                ->label('E-mail')
                ->email()
                ->maxLength(255)
                ->dehydrateStateUsing(fn (?string $state): ?string => $state === null || $state === '' ? null : mb_strtolower($state)),
        ];
    }
}
