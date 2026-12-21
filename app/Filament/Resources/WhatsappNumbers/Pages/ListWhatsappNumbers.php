<?php

namespace App\Filament\Resources\WhatsappNumbers\Pages;

use App\Actions\Whatsapp\ImportMetaPhoneNumbers;
use App\Actions\Whatsapp\ListMetaPhoneNumbers;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Filament\Resources\WhatsappNumbers\WhatsappNumberResource;
use App\Models\WhatsappNumber;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

class ListWhatsappNumbers extends ListRecords
{
    public const string FETCH_FAILED_TITLE = 'Não foi possível buscar da Meta';

    public const string NOTHING_IMPORTED_TITLE = 'Nenhum número cadastrado';

    protected static string $resource = WhatsappNumberResource::class;

    /**
     * The numbers of the account at Meta, as `ListMetaPhoneNumbers` gave them when "Buscar da Meta" opened. Only
     * what the window shows: the import reads Meta again and decides by itself.
     *
     * @var list<array{id: string, phone: string|null, formatted_phone: string, mark: string, reason: string|null}>
     */
    #[Locked]
    public array $metaPhoneNumbers = [];

    protected function getHeaderActions(): array
    {
        return [
            $this->fetchFromMetaAction(),
            CreateAction::make(),
        ];
    }

    /**
     * "Buscar da Meta": lists the numbers of the account at Meta and registers the chosen ones. The page only calls
     * the two Actions; it never talks to Meta itself.
     */
    private function fetchFromMetaAction(): Action
    {
        return Action::make('fetchFromMeta')
            ->label('Buscar da Meta')
            ->icon(Heroicon::OutlinedCloudArrowDown)
            ->color('gray')
            ->visible(fn (): bool => Gate::allows('create', WhatsappNumber::class))
            ->modalHeading('Números da conta na Meta')
            ->modalDescription('Escolha os números para cadastrar. O que já está cadastrado ou não pode ser cadastrado aparece marcado e não pode ser escolhido. Nada é alterado na Meta.')
            ->modalSubmitActionLabel('Cadastrar escolhidos')
            ->mountUsing(function (Action $action, ?Schema $schema): void {
                try {
                    $this->metaPhoneNumbers = app(ListMetaPhoneNumbers::class)->handle();
                } catch (WhatsappActionNotAllowed $exception) {
                    Notification::make()->danger()->title(self::FETCH_FAILED_TITLE)->body($exception->getMessage())->send();

                    $action->halt();
                }

                $schema?->fill();
            })
            ->schema([
                CheckboxList::make('phone_number_ids')
                    ->label('Números')
                    ->required()
                    ->validationMessages(['required' => 'Escolha ao menos um número.'])
                    ->options(fn (): array => array_column($this->metaPhoneNumbers, 'formatted_phone', 'id'))
                    ->descriptions(fn (): array => array_map(
                        fn (array $number): string => 'Id na Meta: '.$number['id'].($number['reason'] === null ? '' : ' · '.$number['reason']),
                        array_column($this->metaPhoneNumbers, null, 'id'),
                    ))
                    ->disableOptionWhen(fn (int|string $value): bool => $this->metaPhoneNumberMark($value) !== ListMetaPhoneNumbers::REGISTRABLE)
                    ->helperText(fn (): ?string => $this->metaPhoneNumbers === [] ? 'A conta ainda não tem nenhum número na Meta.' : null),
            ])
            ->action(function (array $data): void {
                Gate::authorize('create', WhatsappNumber::class);

                try {
                    $created = app(ImportMetaPhoneNumbers::class)->handle((array) ($data['phone_number_ids'] ?? []));
                } catch (WhatsappActionNotAllowed $exception) {
                    WhatsappNumberResource::notifyNotSaved($exception);

                    return;
                }

                if ($created === 0) {
                    Notification::make()
                        ->warning()
                        ->title(self::NOTHING_IMPORTED_TITLE)
                        ->body('Os números escolhidos já estão cadastrados, não podem ser cadastrados ou não estão mais na conta da Meta.')
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title($created === 1 ? '1 número cadastrado' : "{$created} números cadastrados")
                    ->send();
            });
    }

    private function metaPhoneNumberMark(int|string $id): ?string
    {
        foreach ($this->metaPhoneNumbers as $number) {
            if ($number['id'] === (string) $id) {
                return $number['mark'];
            }
        }

        return null;
    }
}
