<?php

namespace App\Filament\Pages;

use App\Actions\Whatsapp\EnsureWhatsappVerifyToken;
use App\Actions\Whatsapp\RotateWhatsappVerifyToken;
use App\Actions\Whatsapp\SaveWhatsappCredentials;
use App\Actions\Whatsapp\TestWhatsappConnection;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Models\Setting;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Support\TenantSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Configurações → WhatsApp: the account of the company at Meta, its access token and the secret of its
 * application, plus the webhook address and the verification code to paste at Meta. The token and the secret
 * never go back to the browser: their fields always open empty and are emptied again after every save; the
 * screen only says whether each one is filled in. The policy decides who gets here and the Actions do the work.
 *
 * @property-read Schema $form
 */
class WhatsappSettings extends Page
{
    public const string FILLED = 'Preenchido';

    public const string NOT_FILLED = 'Não preenchido';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = 'Configurações';

    protected static ?string $navigationLabel = 'WhatsApp';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'WhatsApp';

    protected static ?string $slug = 'configuracoes/whatsapp';

    protected string $view = 'filament.pages.whatsapp-settings';

    /**
     * The state of the form. The token and the secret are here only between typing and saving.
     *
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * What the last "Testar conexão" found, as plain data for the view: no model and no token.
     *
     * @var array{successful: bool, message: string, numbers: list<array{phone: string, id: string}>}|null
     */
    public ?array $connectionReport = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('configureWhatsapp', Setting::class) ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'business_account_id' => TenantSettings::whatsappBusinessAccountId(),
            'token' => '',
            'app_secret' => '',
            'webhook_url' => route('webhooks.whatsapp'),
            'verify_token' => app(EnsureWhatsappVerifyToken::class)->handle(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Credenciais da Meta')
                    ->description('Os dados da conta do WhatsApp desta empresa na Meta. Por segurança, o token e o segredo nunca são mostrados: deixe o campo vazio para manter o valor guardado.')
                    ->schema([
                        TextInput::make('business_account_id')
                            ->label(WhatsappAccountApi::FIELD_ACCOUNT)
                            ->required()
                            ->maxLength(40),
                        TextInput::make('token')
                            ->label(WhatsappAccountApi::FIELD_TOKEN)
                            ->password()
                            ->autocomplete('new-password')
                            ->hint(fn (): string => self::status(TenantSettings::whatsappToken() !== null)),
                        TextInput::make('app_secret')
                            ->label('Segredo do aplicativo')
                            ->password()
                            ->autocomplete('new-password')
                            ->hint(fn (): string => self::status(TenantSettings::whatsappAppSecret() !== null)),
                    ]),
                Section::make('Webhook')
                    ->description('Cole estes dois valores na configuração do webhook do aplicativo na Meta.')
                    ->schema([
                        TextInput::make('webhook_url')
                            ->label('Endereço do webhook')
                            ->readOnly()
                            ->copyable(copyMessage: 'Endereço copiado')
                            ->dehydrated(false),
                        TextInput::make('verify_token')
                            ->label('Código de verificação')
                            ->readOnly()
                            ->copyable(copyMessage: 'Código copiado')
                            ->dehydrated(false),
                    ]),
            ])
            ->statePath('data');
    }

    /**
     * Saves what was typed: the account always, the token and the secret only when filled in. Their fields go
     * back to empty in the same response, whatever happens.
     */
    public function save(): void
    {
        $this->authorize('configureWhatsapp', Setting::class);

        try {
            /** @var array{business_account_id?: string|null, token?: string|null, app_secret?: string|null} $state */
            $state = $this->form->getState();

            app(SaveWhatsappCredentials::class)->handle(
                (string) ($state['business_account_id'] ?? ''),
                $state['token'] ?? null,
                $state['app_secret'] ?? null,
            );

            Notification::make()->success()->title('Configurações do WhatsApp salvas')->send();
        } catch (WhatsappActionNotAllowed $e) {
            Notification::make()->danger()->title('Configurações não salvas')->body($e->getMessage())->send();
        } finally {
            $this->data['token'] = '';
            $this->data['app_secret'] = '';
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testConnection')
                ->label('Testar conexão')
                ->icon(Heroicon::OutlinedSignal)
                ->action(function (): void {
                    $this->authorize('configureWhatsapp', Setting::class);

                    $report = app(TestWhatsappConnection::class)->handle();

                    $this->connectionReport = [
                        'successful' => $report->successful,
                        'message' => $report->message,
                        'numbers' => $report->numbers,
                    ];
                }),
            Action::make('rotateVerifyToken')
                ->label('Gerar novo código')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Gerar novo código de verificação?')
                ->modalDescription('O código atual deixa de valer na Meta na hora. Depois de gerar, cole o código novo na configuração do webhook do aplicativo na Meta.')
                ->modalSubmitActionLabel('Gerar novo código')
                ->action(function (): void {
                    $this->authorize('configureWhatsapp', Setting::class);

                    $this->data['verify_token'] = app(RotateWhatsappVerifyToken::class)->handle();

                    Notification::make()->success()->title('Novo código de verificação gerado')->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'tutorialUrl' => WhatsappTutorial::getUrl(),
        ];
    }

    private static function status(bool $filled): string
    {
        return $filled ? self::FILLED : self::NOT_FILLED;
    }
}
