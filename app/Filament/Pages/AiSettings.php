<?php

namespace App\Filament\Pages;

use App\Actions\Ai\AiSettingsActionNotAllowed;
use App\Actions\Ai\CreateSuggestedKnowledge;
use App\Actions\Ai\SaveAiSettings;
use App\Actions\Ai\TurnAiOff;
use App\Actions\Ai\TurnAiOn;
use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Enums\SegmentStatus;
use App\Models\AiKnowledge;
use App\Models\Conversation;
use App\Models\Setting;
use App\Models\Stage;
use App\Models\User;
use App\Support\Ai\AiConfiguration;
use App\Support\Ai\AiUsageMeter;
use App\Support\Ai\PromptBuilder;
use App\Support\Ai\Segment;
use App\Support\Ai\SegmentCatalog;
use App\Support\Ai\SuggestedKnowledgeResult;
use App\Support\TenantSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use UnitEnum;

/**
 * Configurações → IA: how the AI of the company introduces itself, what it knows and does, where it hands off to
 * and whether it is on, plus how much of the month it used. The policy decides who gets here and the Actions
 * validate and save; the fields carry the names of the properties of `AiConfiguration`, which is also how a
 * refusal finds its field.
 *
 * @property-read Schema $form
 */
class AiSettings extends Page
{
    /** Where the steps of the tutorial land on this screen. */
    public const string SITUATION_ANCHOR = 'situacao';

    public const string SEGMENT_ANCHOR = 'segmento';

    public const string STYLE_ANCHOR = 'estilo';

    public const string COMPANY_TEXT_ANCHOR = 'texto-da-empresa';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Configurações';

    protected static ?string $navigationLabel = 'IA';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'IA';

    protected static ?string $slug = 'configuracoes/ia';

    protected string $view = 'filament.pages.ai-settings';

    /**
     * The state of the form, by the names of the properties of `AiConfiguration`.
     *
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * The prompt just asked for. Not public on purpose: it lives for one response, so it never stays on the
     * screen describing a form that has changed, nor travels in the state of the component.
     */
    protected ?string $promptPreview = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('configureAi', Setting::class) ?? false;
    }

    public function mount(): void
    {
        $this->fillFromSettings();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identidade')
                    ->description('Como a IA se apresenta aos clientes da empresa.')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nome da IA')
                            ->markAsRequired()
                            ->helperText('Até '.AiConfiguration::NAME_MAX.' caracteres, sem asterisco.'),
                    ]),
                Section::make('Segmento')
                    ->key('segment-section')
                    ->id(self::SEGMENT_ANCHOR)
                    ->description('O ramo da empresa. Ele define o que a IA pergunta e os cuidados que ela toma.')
                    ->extraAttributes(['class' => 'lara-touch-actions scroll-mt-20'])
                    ->footerActions([$this->createSuggestedKnowledgeAction()])
                    ->schema([
                        Select::make('segment')
                            ->label('Segmento da empresa')
                            ->placeholder('Escolha um segmento')
                            ->options(fn (): array => self::segmentOptions())
                            ->helperText('Escolher um segmento preenche o estilo, as funções e um rascunho do texto da empresa. Tudo pode ser mudado antes de salvar.')
                            ->live()
                            ->afterStateUpdated(fn (mixed $state) => $this->applySuggestionsOf(self::segmentNamed($state))),
                        Callout::make('Segmento em rascunho')
                            ->description('Os textos deste segmento ainda não foram provados em conversas de verdade: teste a IA no Simulador antes de ligar.')
                            ->warning()
                            ->visible(fn (Get $get): bool => self::segmentNamed($get('segment'))?->status === SegmentStatus::Draft),
                    ]),
                Section::make('Estilo')
                    ->id(self::STYLE_ANCHOR)
                    ->extraAttributes(['class' => 'scroll-mt-20'])
                    ->description('Como a IA escreve para os clientes.')
                    ->columns(['lg' => 2])
                    ->schema([
                        self::styleSelect('tone', 'Tom', AiTone::cases()),
                        self::styleSelect('address', 'Tratamento', AiAddress::cases()),
                        self::styleSelect('emoji', 'Emoji', AiEmoji::cases()),
                        self::styleSelect('length', 'Tamanho das respostas', AiReplyLength::cases()),
                    ]),
                Section::make('Funções')
                    ->description('O que a IA faz na conversa e para onde ela passa o cliente.')
                    ->schema([
                        CheckboxList::make('functions')
                            ->label('Funções ligadas')
                            ->options(self::functionOptions())
                            ->descriptions([
                                AiFunction::Sdr->value => 'Entende o que o cliente procura e passa a conversa pronta para a equipe.',
                                AiFunction::Sale->value => 'Apresenta o que a empresa vende, só com o que está no Conhecimento, até o pedido ficar pronto para a equipe.',
                                AiFunction::Scheduling->value => 'Combina dia e horário com o cliente.',
                                AiFunction::FollowUp->value => 'Volta a falar com quem parou de responder.',
                                AiFunction::ClosingTriggers->value => 'Conduz o cliente à decisão de compra.',
                                AiFunction::AfterSale->value => 'Acompanha o cliente depois da compra.',
                            ])
                            ->disableOptionWhen(fn (string $value): bool => ! (AiFunction::tryFrom($value)?->isAvailable() ?? false)),
                        Select::make('handoffStageId')
                            ->label('Etapa de destino')
                            ->placeholder('A etapa marcada na tela de Etapas')
                            ->options(fn (): array => self::handoffStageOptions())
                            ->helperText('Para onde vai a conversa que a IA passa à equipe.'),
                    ]),
                Section::make('Texto da empresa')
                    ->id(self::COMPANY_TEXT_ANCHOR)
                    ->extraAttributes(['class' => 'scroll-mt-20'])
                    ->description('O que a empresa é, o que vende e como atende. A IA responde com base neste texto e no Conhecimento.')
                    ->schema([
                        Textarea::make('companyText')
                            ->label('Texto da empresa')
                            ->rows(12)
                            ->hint(fn (?string $state): HtmlString => self::characterCounter($state)),
                    ]),
                Section::make('Atendimento humano')
                    ->description('O que a IA informa sobre o atendimento da equipe.')
                    ->schema([
                        TextInput::make('businessHours')
                            ->label('Horário do atendimento humano')
                            ->helperText('Completa a frase "o atendimento humano funciona ...". Até '.AiConfiguration::BUSINESS_HOURS_MAX.' caracteres.'),
                        TextInput::make('googleReviewsUrl')
                            ->label('Link de avaliações')
                            ->placeholder('https://')
                            ->helperText('Opcional. Precisa começar com https://.'),
                    ]),
                Section::make('Avisos')
                    ->description('Quando fechar uma conversa calada e quando avisar que a IA não respondeu.')
                    ->schema([
                        TextInput::make('silenceHours')
                            ->label('Horas de silêncio até fechar a conversa')
                            ->inputMode('numeric')
                            ->markAsRequired()
                            ->helperText('De '.AiConfiguration::SILENCE_HOURS_MIN.' a '.AiConfiguration::SILENCE_HOURS_MAX.' horas.'),
                        TextInput::make('replyAlertMinutes')
                            ->label('Minutos até o aviso de IA sem responder')
                            ->inputMode('numeric')
                            ->markAsRequired()
                            ->helperText('De '.AiConfiguration::ALERT_MINUTES_MIN.' a '.AiConfiguration::ALERT_MINUTES_MAX.' minutos.'),
                        TextInput::make('replyAlertEmails')
                            ->label('E-mails que recebem o aviso')
                            ->helperText('Separe por vírgula. Vazio: o aviso aparece só no sino do painel.'),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $this->authorize('configureAi', Setting::class);

        $configuration = $this->configurationInForm('Configurações não salvas');

        if ($configuration === null) {
            return;
        }

        try {
            app(SaveAiSettings::class)->handle($configuration);
        } catch (AiSettingsActionNotAllowed $e) {
            $this->refuse($e, 'Configurações não salvas');

            return;
        }

        $this->fillFromSettings();

        Notification::make()->success()->title('Configurações da IA salvas')->send();
    }

    /**
     * Shows the prompt the form as it is now would give, saving nothing.
     */
    public function previewPrompt(): void
    {
        $this->authorize('configureAi', Setting::class);

        $configuration = $this->configurationInForm('Prévia não montada');

        $this->promptPreview = $configuration === null ? null : PromptBuilder::build($configuration);
    }

    public function turnOnAction(): Action
    {
        return Action::make('turnOn')
            ->label('Ligar a IA')
            ->icon(Heroicon::OutlinedPlay)
            ->visible(fn (): bool => ! TenantSettings::aiConfiguration()->enabled)
            ->action(function (): void {
                $this->authorize('configureAi', Setting::class);

                try {
                    app(TurnAiOn::class)->handle();
                } catch (AiSettingsActionNotAllowed $e) {
                    $this->refuse($e, 'A IA continua desligada');

                    return;
                }

                Notification::make()->success()->title('IA ligada')->send();
            });
    }

    public function turnOffAction(): Action
    {
        return Action::make('turnOff')
            ->label('Desligar a IA')
            ->icon(Heroicon::OutlinedPause)
            ->color('danger')
            ->visible(fn (): bool => TenantSettings::aiConfiguration()->enabled)
            ->requiresConfirmation()
            ->modalHeading('Desligar a IA?')
            ->modalDescription(fn (): string => self::turnOffWarning(Conversation::query()->openWithAi()->count()))
            ->modalSubmitActionLabel('Desligar a IA')
            ->action(function (): void {
                $this->authorize('configureAi', Setting::class);

                $count = app(TurnAiOff::class)->handle();

                Notification::make()
                    ->success()
                    ->title('IA desligada')
                    ->body(match ($count) {
                        0 => null,
                        1 => '1 conversa está sendo transferida à equipe.',
                        default => "{$count} conversas estão sendo transferidas à equipe.",
                    })
                    ->send();
            });
    }

    /**
     * Mounted when a segment is chosen and the text of the company is already written. Cancelling keeps the text.
     */
    public function replaceCompanyTextAction(): Action
    {
        return Action::make('replaceCompanyText')
            ->requiresConfirmation()
            ->modalHeading('Substituir o texto da empresa?')
            ->modalDescription(fn (): string => 'O estilo e as funções já seguem o segmento '
                .(self::segmentNamed($this->data['segment'] ?? null)->name ?? 'escolhido')
                .'. O texto da empresa já está escrito: quer trocá-lo pelo rascunho desse segmento? Nada é salvo até você clicar em Salvar.')
            ->modalSubmitActionLabel('Substituir o texto')
            ->modalCancelActionLabel('Manter o meu texto')
            ->action(function (): void {
                $segment = self::segmentNamed($this->data['segment'] ?? null);

                if ($segment !== null) {
                    $this->data['companyText'] = $segment->companyTextDraft();
                }
            });
    }

    /**
     * Creates the items of the segment in the form, saved or not: they wait under test in Conhecimento da IA.
     */
    private function createSuggestedKnowledgeAction(): Action
    {
        return Action::make('createSuggestedKnowledge')
            ->label('Criar o Conhecimento sugerido')
            ->icon(Heroicon::OutlinedBookOpen)
            ->color('gray')
            ->visible(fn (): bool => (self::segmentNamed($this->data['segment'] ?? null)->suggestedKnowledge ?? []) !== []
                && (auth()->user()?->can('create', AiKnowledge::class) ?? false))
            ->action(function (): void {
                $this->authorize('configureAi', Setting::class);
                // The items land in Conhecimento da IA: whoever may not teach the AI may not create them either.
                $this->authorize('create', AiKnowledge::class);

                try {
                    $result = app(CreateSuggestedKnowledge::class)->handle(
                        (string) ($this->data['segment'] ?? ''),
                        auth()->user() instanceof User ? auth()->user()->id : null,
                    );
                } catch (AiSettingsActionNotAllowed $e) {
                    $this->refuse($e, 'Conhecimento não criado');

                    return;
                }

                $this->tellSuggestedKnowledge($result);
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'enabled' => TenantSettings::aiConfiguration()->enabled,
            'usage' => AiUsageMeter::current(),
            'promptPreview' => $this->promptPreview,
            'situationAnchor' => self::SITUATION_ANCHOR,
            'tutorialUrl' => AiTutorial::getUrl(),
            'simulatorUrl' => AiSimulator::canAccess() ? AiSimulator::getUrl() : null,
        ];
    }

    /**
     * A chosen segment or stage that is no longer in its list opens as not chosen, which is how the AI treats it.
     */
    private function fillFromSettings(): void
    {
        $configuration = TenantSettings::aiConfiguration();

        $this->form->fill([
            'name' => $configuration->name,
            'segment' => array_key_exists((string) $configuration->segment, self::segmentOptions()) ? $configuration->segment : null,
            'tone' => $configuration->tone->value,
            'address' => $configuration->address->value,
            'emoji' => $configuration->emoji->value,
            'length' => $configuration->length->value,
            'functions' => array_map(fn (AiFunction $function): string => $function->value, $configuration->functions),
            'handoffStageId' => array_key_exists((int) $configuration->handoffStageId, self::handoffStageOptions()) ? $configuration->handoffStageId : null,
            'companyText' => $configuration->companyText,
            'businessHours' => $configuration->businessHours,
            'googleReviewsUrl' => $configuration->googleReviewsUrl,
            'silenceHours' => $configuration->silenceHours,
            'replyAlertMinutes' => $configuration->replyAlertMinutes,
            'replyAlertEmails' => $configuration->replyAlertEmails,
        ]);
    }

    /**
     * Puts in the form what the segment suggests, saving nothing. A text already written is only replaced after the
     * person confirms.
     */
    private function applySuggestionsOf(?Segment $segment): void
    {
        if ($segment === null) {
            return;
        }

        $this->data = [
            ...$this->data ?? [],
            ...array_map(fn (AiTone|AiAddress|AiEmoji|AiReplyLength $choice): string => $choice->value, $segment->suggestedStyle),
            'functions' => array_map(fn (AiFunction $function): string => $function->value, $segment->suggestedFunctions),
        ];

        if (blank($this->data['companyText'] ?? null)) {
            $this->data['companyText'] = $segment->companyTextDraft();

            return;
        }

        $this->mountAction('replaceCompanyText');
    }

    private function tellSuggestedKnowledge(SuggestedKnowledgeResult $result): void
    {
        $title = match ($result->created) {
            0 => 'Nenhum item criado em Conhecimento da IA',
            1 => '1 item criado em Conhecimento da IA',
            default => "{$result->created} itens criados em Conhecimento da IA",
        };

        $body = array_filter([
            $result->created > 0 ? 'Os itens criados estão em teste: só o Simulador os usa. Complete os trechos com "[completar]" antes de ativar.' : null,
            match ($result->repeated) {
                0 => null,
                1 => '1 já existia com o mesmo título.',
                default => "{$result->repeated} já existiam com o mesmo título.",
            },
            match ($result->leftOut) {
                0 => null,
                1 => '1 ficou de fora: o limite é de '.AiKnowledge::IN_USE_LIMIT.' conhecimentos em uso.',
                default => "{$result->leftOut} ficaram de fora: o limite é de ".AiKnowledge::IN_USE_LIMIT.' conhecimentos em uso.',
            },
        ]);

        Notification::make()
            ->status($result->created > 0 ? 'success' : 'warning')
            ->title($title)
            ->body(implode(' ', $body))
            ->send();
    }

    /**
     * What the form describes now, or null when a value does not fit its field, already shown as an error.
     */
    private function configurationInForm(string $refusalTitle): ?AiConfiguration
    {
        try {
            return SaveAiSettings::configurationFrom($this->form->getState());
        } catch (AiSettingsActionNotAllowed $e) {
            $this->refuse($e, $refusalTitle);

            return null;
        }
    }

    /**
     * Tells what is wrong in a notification and, when it is about a field of the form, next to it too.
     */
    private function refuse(AiSettingsActionNotAllowed $refusal, string $title): void
    {
        if (array_key_exists($refusal->field, $this->data ?? [])) {
            $this->addError("data.{$refusal->field}", $refusal->getMessage());
        }

        Notification::make()->danger()->title($title)->body($refusal->getMessage())->send();
    }

    private static function turnOffWarning(int $conversations): string
    {
        $transfer = match ($conversations) {
            0 => 'Nenhuma conversa aberta está com a IA agora.',
            1 => '1 conversa aberta com a IA será transferida à equipe.',
            default => "{$conversations} conversas abertas com a IA serão transferidas à equipe.",
        };

        return "{$transfer} As conversas novas passam a chegar direto para a equipe.";
    }

    /**
     * How many characters the text has against its limit, counted in the browser while the person types.
     */
    private static function characterCounter(?string $text): HtmlString
    {
        $count = Number::format(mb_strlen((string) $text), locale: 'pt_BR');
        $limit = Number::format(AiConfiguration::COMPANY_TEXT_MAX, locale: 'pt_BR');

        return new HtmlString(
            '<span x-data data-company-text-counter>'
            ."<span x-text=\"Array.from(\$wire.data.companyText ?? '').length.toLocaleString('pt-BR')\">{$count}</span>"
            ." de {$limit} caracteres</span>",
        );
    }

    /**
     * One of the lists of the style. It always has a value, so there is no empty choice.
     *
     * @param  list<AiTone|AiAddress|AiEmoji|AiReplyLength>  $cases
     */
    private static function styleSelect(string $field, string $label, array $cases): Select
    {
        $options = [];

        foreach ($cases as $case) {
            $options[$case->value] = $case->label();
        }

        return Select::make($field)
            ->label($label)
            ->options($options)
            ->selectablePlaceholder(false);
    }

    /**
     * The segment of the catalog with the identifier in the form, whatever the browser sent there.
     */
    private static function segmentNamed(mixed $id): ?Segment
    {
        return is_string($id) ? SegmentCatalog::find($id) : null;
    }

    /**
     * @return array<string, string>
     */
    private static function segmentOptions(): array
    {
        $options = [];

        foreach (SegmentCatalog::all() as $segment) {
            $options[$segment->id] = $segment->status === SegmentStatus::Draft ? "{$segment->name} (rascunho)" : $segment->name;
        }

        return $options;
    }

    /**
     * Every function, the ones that do not exist yet included: those are announced, and cannot be turned on.
     *
     * @return array<string, string>
     */
    private static function functionOptions(): array
    {
        $options = [];

        foreach (AiFunction::cases() as $function) {
            $options[$function->value] = $function->isAvailable() ? $function->label() : "{$function->label()} (em breve)";
        }

        return $options;
    }

    /**
     * @return array<int, string>
     */
    private static function handoffStageOptions(): array
    {
        return Stage::query()->active()->humanHandled()->ordered()->pluck('name', 'id')->all();
    }
}
