<?php

namespace App\Filament\Resources\WhatsappTemplates\Pages;

use App\Actions\Whatsapp\ImportMetaTemplates;
use App\Actions\Whatsapp\ListMetaTemplates;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Filament\Resources\WhatsappTemplates\WhatsappTemplateResource;
use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

class ListWhatsappTemplates extends ListRecords
{
    public const string FETCH_FAILED_TITLE = 'Não foi possível buscar da Meta';

    public const string NOT_SAVED_TITLE = 'Modelos não cadastrados';

    public const string NOTHING_IMPORTED_TITLE = 'Nenhum modelo cadastrado';

    public const string NO_NUMBER = 'Cadastre um número do WhatsApp antes de buscar os modelos: cada modelo sai por um número cadastrado.';

    protected static string $resource = WhatsappTemplateResource::class;

    /**
     * The approved templates of the account at Meta, as `ListMetaTemplates` gave them when "Buscar da Meta" opened.
     * Only what the window shows: the import reads Meta again and decides by itself.
     *
     * @var list<array{key: string, name: string, language: string, category: string, body: string|null, mark: string, reason: string|null}>
     */
    #[Locked]
    public array $metaTemplates = [];

    /** Whether the company had a registered number when "Buscar da Meta" opened. */
    #[Locked]
    public bool $hasWhatsappNumbers = false;

    protected function getHeaderActions(): array
    {
        return [
            $this->fetchFromMetaAction(),
            CreateAction::make(),
        ];
    }

    /**
     * "Buscar da Meta": lists the approved templates of the account at Meta and registers the chosen ones for the
     * chosen number. The page only calls the two Actions; it never talks to Meta itself.
     */
    private function fetchFromMetaAction(): Action
    {
        return Action::make('fetchFromMeta')
            ->label('Buscar da Meta')
            ->icon(Heroicon::OutlinedCloudArrowDown)
            ->color('gray')
            ->visible(fn (): bool => Gate::allows('create', WhatsappTemplate::class))
            ->modalHeading('Modelos aprovados na Meta')
            ->modalDescription(fn (): ?string => $this->hasWhatsappNumbers
                ? 'Escolha os modelos para cadastrar e o número por onde eles saem. O que já está cadastrado ou não pode ser cadastrado aparece marcado, com o motivo, e não pode ser escolhido. Nada é alterado na Meta.'
                : null)
            ->modalSubmitActionLabel('Cadastrar escolhidos')
            ->modalSubmitAction(fn (Action $action): Action|false => $this->hasWhatsappNumbers ? $action : false)
            ->mountUsing(function (Action $action, ?Schema $schema): void {
                $this->metaTemplates = [];
                $this->hasWhatsappNumbers = WhatsappNumber::query()->exists();

                if ($this->hasWhatsappNumbers) {
                    try {
                        $this->metaTemplates = app(ListMetaTemplates::class)->handle();
                    } catch (WhatsappActionNotAllowed $exception) {
                        Notification::make()->danger()->title(self::FETCH_FAILED_TITLE)->body($exception->getMessage())->send();

                        $action->halt();
                    }
                }

                $schema?->fill();
            })
            ->schema([
                Text::make(self::NO_NUMBER)
                    ->visible(fn (): bool => ! $this->hasWhatsappNumbers),
                Select::make('whatsapp_number_id')
                    ->label('Número por onde os modelos saem')
                    ->options(fn (): array => WhatsappNumber::query()->orderBy('label')->pluck('label', 'id')->all())
                    ->default(fn (): ?int => WhatsappNumber::default()?->id)
                    ->required()
                    ->visible(fn (): bool => $this->hasWhatsappNumbers),
                CheckboxList::make('templates')
                    ->label('Modelos')
                    ->required()
                    ->validationMessages(['required' => 'Escolha ao menos um modelo.'])
                    ->options(fn (): array => array_column($this->metaTemplates, 'name', 'key'))
                    ->descriptions(fn (): array => array_map(
                        fn (array $template): string => implode(' · ', array_filter([
                            $template['language'],
                            $template['category'],
                            $template['body'],
                            $template['reason'],
                        ])),
                        array_column($this->metaTemplates, null, 'key'),
                    ))
                    ->disableOptionWhen(fn (int|string $value): bool => $this->metaTemplateMark((string) $value) !== ListMetaTemplates::REGISTRABLE)
                    ->helperText(fn (): ?string => $this->metaTemplates === [] ? 'A conta ainda não tem nenhum modelo aprovado na Meta.' : null)
                    ->visible(fn (): bool => $this->hasWhatsappNumbers),
            ])
            ->action(function (array $data): void {
                Gate::authorize('create', WhatsappTemplate::class);

                try {
                    $created = app(ImportMetaTemplates::class)->handle(
                        (array) ($data['templates'] ?? []),
                        (int) ($data['whatsapp_number_id'] ?? 0),
                    );
                } catch (WhatsappActionNotAllowed $exception) {
                    Notification::make()->danger()->title(self::NOT_SAVED_TITLE)->body($exception->getMessage())->send();

                    return;
                }

                if ($created === 0) {
                    Notification::make()
                        ->warning()
                        ->title(self::NOTHING_IMPORTED_TITLE)
                        ->body('Os modelos escolhidos já estão cadastrados neste número, não podem ser cadastrados ou não estão mais aprovados na Meta.')
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title($created === 1 ? '1 modelo cadastrado' : "{$created} modelos cadastrados")
                    ->send();
            });
    }

    private function metaTemplateMark(string $key): ?string
    {
        foreach ($this->metaTemplates as $template) {
            if ($template['key'] === $key) {
                return $template['mark'];
            }
        }

        return null;
    }
}
